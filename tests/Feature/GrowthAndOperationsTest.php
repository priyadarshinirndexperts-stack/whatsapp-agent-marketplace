<?php

namespace Tests\Feature;

use App\Domains\Inbox\Enums\ConversationHandlingMode;
use App\Domains\Inbox\Models\Contact;
use App\Domains\Inbox\Models\Conversation;
use App\Domains\KnowledgeHub\Enums\KnowledgeSourceType;
use App\Domains\KnowledgeHub\Models\KnowledgeSource;
use App\Domains\Marketplace\Models\AgentTemplate;
use App\Domains\Marketplace\Models\InstalledAgent;
use App\Domains\WhatsApp\Enums\WhatsAppAccountStatus;
use App\Domains\WhatsApp\Models\WhatsAppAccount;
use App\Enums\BusinessRole;
use App\Livewire\Auth\Login;
use App\Livewire\Inbox\TeamInbox;
use App\Livewire\KnowledgeHub\KnowledgeManager;
use App\Livewire\Marketplace\OnboardingWizard;
use App\Livewire\Profile\UserProfile;
use App\Livewire\Team\TeamManager;
use App\Livewire\WhatsApp\AccountsManager;
use App\Models\Business;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

class GrowthAndOperationsTest extends TestCase
{
    use RefreshDatabase;

    public function test_meta_embedded_signup_exchanges_code_subscribes_waba_and_links_client_line(): void
    {
        config([
            'whatsapp.meta_app_id' => '1629004918155079',
            'whatsapp.app_secret' => 'secret_hex_1234567890abcdef1234',
            'whatsapp.embedded_signup_config_id' => 'cfg_embedded_999',
        ]);

        Http::fake([
            'https://graph.facebook.com/*/oauth/access_token*' => Http::response([
                'access_token' => 'EAA_CLIENT_LONG_LIVED_TOKEN',
                'token_type' => 'bearer',
            ], 200),
            'https://graph.facebook.com/*/9988776655/subscribed_apps' => Http::response([
                'success' => true,
            ], 200),
            'https://graph.facebook.com/*/1122334455*' => Http::response([
                'id' => '1122334455',
                'display_phone_number' => '+91 98111 22334',
                'verified_name' => 'Sunrise Dental Clinic',
                'quality_rating' => 'GREEN',
            ], 200),
        ]);

        $owner = User::factory()->create();
        $business = Business::factory()->create(['name' => 'Sunrise Dental Clinic']);
        $business->users()->attach($owner->id, ['role' => BusinessRole::Owner->value]);

        $this->actingAs($owner);

        Livewire::test(AccountsManager::class)
            ->call('completeEmbeddedSignup', 'oauth_code_abc', '9988776655', '1122334455')
            ->assertHasNoErrors()
            ->assertSee('+91 98111 22334')
            ->assertSee('Sunrise Dental Clinic');

        $account = WhatsAppAccount::query()->where('phone_number_id', '1122334455')->firstOrFail();
        $this->assertSame($business->id, $account->business_id);
        $this->assertSame('9988776655', $account->waba_id);
        $this->assertSame('EAA_CLIENT_LONG_LIVED_TOKEN', $account->access_token);
        $this->assertSame(WhatsAppAccountStatus::Connected, $account->status);

        Http::assertSent(fn (Request $req): bool => str_contains($req->url(), '/9988776655/subscribed_apps') && $req->method() === 'POST');

        // Onboarding wizard can also connect via Embedded Signup and attach the agent
        $template = AgentTemplate::factory()->create();
        $installed = InstalledAgent::factory()->create([
            'business_id' => $business->id,
            'agent_template_id' => $template->id,
            'whatsapp_account_id' => null,
        ]);

        Livewire::test(OnboardingWizard::class, ['installedAgent' => $installed])
            ->call('completeEmbeddedSignupInWizard', 'oauth_code_xyz', '9988776655', '1122334455')
            ->assertSee('WhatsApp channel connected.');

        $this->assertSame($account->id, $installed->fresh()->whatsapp_account_id);
    }

    public function test_team_manager_invites_updates_roles_protects_last_owner_and_blocks_operators(): void
    {
        $owner = User::factory()->create(['name' => 'Dr. Mehta', 'email' => 'owner@clinic.test']);
        $admin = User::factory()->create(['name' => 'Clinic Admin', 'email' => 'admin@clinic.test']);
        $operator = User::factory()->create(['name' => 'Desk Staff', 'email' => 'desk@clinic.test']);
        $existingOutsider = User::factory()->create(['name' => 'Priya Viewer', 'email' => 'priya@clinic.test']);

        $business = Business::factory()->create();
        $business->users()->attach($owner->id, ['role' => BusinessRole::Owner->value]);
        $business->users()->attach($admin->id, ['role' => BusinessRole::Admin->value]);
        $business->users()->attach($operator->id, ['role' => BusinessRole::Operator->value]);

        // Operator & Viewer cannot access Team & Roles
        $this->actingAs($operator);
        $this->get(route('team.index'))->assertForbidden();

        // Owner invites a brand new staff user + attaches an existing user
        $this->actingAs($owner);
        $component = Livewire::test(TeamManager::class)
            ->set('inviteName', 'Ananya Nurse')
            ->set('inviteEmail', 'ananya@clinic.test')
            ->set('inviteRole', BusinessRole::Operator->value)
            ->call('inviteMember')
            ->assertHasNoErrors()
            ->assertSee('ananya@clinic.test');

        $this->assertNotNull($component->get('temporaryPassword'));

        $newStaff = User::query()->where('email', 'ananya@clinic.test')->firstOrFail();
        $this->assertSame(BusinessRole::Operator, $newStaff->roleFor($business));

        Livewire::test(TeamManager::class)
            ->set('inviteName', 'Priya Viewer')
            ->set('inviteEmail', 'priya@clinic.test')
            ->set('inviteRole', BusinessRole::Viewer->value)
            ->call('inviteMember')
            ->assertHasNoErrors();

        $this->assertSame(BusinessRole::Viewer, $existingOutsider->roleFor($business));

        // Cannot demote the last Owner
        Livewire::test(TeamManager::class)
            ->call('updateRole', $owner->id, BusinessRole::Admin->value)
            ->assertSee('at least one Owner');
        $this->assertSame(BusinessRole::Owner, $owner->fresh()->roleFor($business));

        // Admin cannot assign Owner role or remove Owner
        $this->actingAs($admin);
        Livewire::test(TeamManager::class)
            ->call('removeMember', $owner->id)
            ->assertSee('Only a workspace Owner can remove another Owner');

        // Owner can promote/remove normal staff
        $this->actingAs($owner);
        Livewire::test(TeamManager::class)
            ->call('updateRole', $newStaff->id, BusinessRole::Admin->value)
            ->call('removeMember', $existingOutsider->id);

        $this->assertSame(BusinessRole::Admin, $newStaff->fresh()->roleFor($business));
        $this->assertFalse($business->users()->whereKey($existingOutsider->id)->exists());
    }

    public function test_invited_member_with_temporary_password_must_change_password_on_login(): void
    {
        $owner = User::factory()->create();
        $business = Business::factory()->create();
        $business->users()->attach($owner->id, ['role' => BusinessRole::Owner->value]);

        $this->actingAs($owner);

        Livewire::test(TeamManager::class)
            ->set('inviteName', 'Temp Staff')
            ->set('inviteEmail', 'temp.staff@example.com')
            ->set('inviteRole', BusinessRole::Operator->value)
            ->set('invitePassword', 'TempPass#2026')
            ->call('inviteMember')
            ->assertHasNoErrors()
            ->assertSet('temporaryPassword', 'TempPass#2026')
            ->assertSet('invitePassword', '');

        $staff = User::query()->where('email', 'temp.staff@example.com')->firstOrFail();
        $this->assertTrue($staff->must_change_password);
        $this->assertTrue(Hash::check('TempPass#2026', $staff->password));

        Auth::logout();
        session()->invalidate();
        session()->regenerateToken();

        Livewire::test(Login::class)
            ->set('email', 'temp.staff@example.com')
            ->set('password', 'TempPass#2026')
            ->call('authenticate')
            ->assertRedirect(route('profile.index'));

        $this->get('/dashboard')->assertRedirect(route('profile.index'));
        $this->get('/profile')
            ->assertOk()
            ->assertSee('Password update required');

        Livewire::test(UserProfile::class)
            ->set('newPassword', 'PermanentPass#2026')
            ->set('newPassword_confirmation', 'PermanentPass#2026')
            ->call('changePassword')
            ->assertHasNoErrors()
            ->assertSet('statusMessage', 'Password updated successfully.');

        $staff->refresh();
        $this->assertFalse($staff->must_change_password);
        $this->assertTrue(Hash::check('PermanentPass#2026', $staff->password));

        $this->get('/dashboard')->assertOk();
    }

    public function test_team_inbox_sends_approved_template_past_24h_window_and_still_blocks_opted_out(): void
    {
        Http::fake([
            'https://graph.facebook.com/*/messages' => Http::response([
                'messaging_product' => 'whatsapp',
                'messages' => [['id' => 'wamid.tpl.outbound.1']],
            ], 200),
        ]);

        $operator = User::factory()->create();
        $business = Business::factory()->create();
        $business->users()->attach($operator->id, ['role' => BusinessRole::Operator->value]);

        $account = WhatsAppAccount::factory()->create([
            'business_id' => $business->id,
            'status' => WhatsAppAccountStatus::Connected,
        ]);

        $closedWindowContact = Contact::factory()->create([
            'business_id' => $business->id,
            'phone' => '+15551002000',
            'last_inbound_at' => now()->subHours(30),
        ]);

        $closedConversation = Conversation::factory()->create([
            'business_id' => $business->id,
            'whatsapp_account_id' => $account->id,
            'contact_id' => $closedWindowContact->id,
            'handling_mode' => ConversationHandlingMode::Human,
        ]);

        $optedOutContact = Contact::factory()->create([
            'business_id' => $business->id,
            'phone' => '+15551009999',
            'opt_in_status' => 'opted_out',
            'opted_out_at' => now()->subHour(),
            'last_inbound_at' => now()->subHours(30),
        ]);

        $optedOutConversation = Conversation::factory()->create([
            'business_id' => $business->id,
            'whatsapp_account_id' => $account->id,
            'contact_id' => $optedOutContact->id,
            'handling_mode' => ConversationHandlingMode::Paused,
        ]);

        $this->actingAs($operator);

        // Template succeeds when 24h window is closed
        Livewire::test(TeamInbox::class)
            ->call('selectConversation', $closedConversation->id)
            ->set('templateName', 'appointment_reminder')
            ->set('templateLanguage', 'en_US')
            ->set('templateParam', 'Riya')
            ->call('sendTemplateReply')
            ->assertHasNoErrors()
            ->assertSee('Approved WhatsApp template sent.')
            ->assertSee('[Template: appointment_reminder] Riya');

        Http::assertSentCount(1);

        // Template is still blocked if contact opted out via STOP
        Livewire::test(TeamInbox::class)
            ->call('selectConversation', $optedOutConversation->id)
            ->set('templateName', 'appointment_reminder')
            ->set('templateLanguage', 'en_US')
            ->call('sendTemplateReply')
            ->assertSee('Template blocked: contact has opted out');

        Http::assertSentCount(1);
    }

    public function test_knowledge_manager_imports_clean_website_html_and_wordpress_pages_with_ssrf_guard(): void
    {
        Http::fake([
            'https://example-clinic.test/services' => Http::response(
                '<html><head><title>Dental Services &amp; Fees</title><script>alert(1)</script></head><body><nav>Menu</nav><h1>Dental Services</h1><p>Root canal treatment costs $120 and checkup costs $40.</p></body></html>',
                200,
                ['Content-Type' => 'text/html']
            ),
            'https://example-clinic.test/*' => Http::response('', 404),
            'https://llm.example/v1/chat/completions' => Http::response(['choices' => [['message' => ['content' => json_encode(['entries' => [
                ['type' => 'service', 'title' => 'Dental Services & Fees', 'content' => 'Root canal treatment costs $120 and checkup costs $40.'],
            ]])]]]]),
            'https://wp-clinic.test/wp-json/wp/v2/pages' => Http::response([
                [
                    'title' => ['rendered' => 'Clinic Timings &amp; Doctors'],
                    'content' => ['rendered' => '<p>Open Mon-Sat 9 AM to 6 PM with Dr. Mehta and Dr. Kapoor.</p>'],
                ],
                [
                    'title' => ['rendered' => 'Insurance Partners'],
                    'content' => ['rendered' => '<p>We accept Star Health and HDFC Ergo cashless policies.</p>'],
                ],
            ], 200, ['Content-Type' => 'application/json']),
        ]);

        $owner = User::factory()->create();
        $business = Business::factory()->create();
        $business->users()->attach($owner->id, ['role' => BusinessRole::Owner->value]);

        $this->actingAs($owner);

        // Blocks internal/localhost URLs (SSRF protection)
        Livewire::test(KnowledgeManager::class)
            ->call('setEntryMode', 'website')
            ->set('importUrl', 'http://127.0.0.1/secret')
            ->call('importFromWebsite')
            ->assertHasErrors(['importUrl']);

        // Reads a normal website page and saves AI-drafted facts as a pending draft
        config([
            'ai.driver' => 'openai',
            'ai.openai.api_key' => 'test-key',
            'ai.openai.base_url' => 'https://llm.example/v1',
        ]);

        Livewire::test(KnowledgeManager::class)
            ->call('setEntryMode', 'website')
            ->set('importUrl', 'https://example-clinic.test/services')
            ->call('importFromWebsite')
            ->assertHasNoErrors()
            ->assertSeeInOrder(['Read 1', 'page', 'and added', '1 new', 'entry.']);

        $htmlSource = KnowledgeSource::query()
            ->where('business_id', $business->id)
            ->where('title', 'Dental Services & Fees')
            ->with('latestVersion', 'approvedVersion')
            ->firstOrFail();

        $this->assertNull($htmlSource->approvedVersion);
        $this->assertStringContainsString('Root canal treatment costs $120', (string) $htmlSource->latestVersion->content);
        Http::assertSent(fn (Request $request): bool => str_contains($request->url(), 'llm.example')
            && ! str_contains($request['messages'][1]['content'], 'alert(1)'));

        // Imports WordPress REST pages approved immediately
        Livewire::test(KnowledgeManager::class)
            ->call('setEntryMode', 'website')
            ->set('importUrl', 'https://wp-clinic.test/wp-json/wp/v2/pages')
            ->set('importUrlType', KnowledgeSourceType::Website->value)
            ->set('importUrlApprove', true)
            ->call('importFromWebsite')
            ->assertHasNoErrors()
            ->assertSee('Imported 2 website entry(s) (approved)');

        $this->assertDatabaseHas('knowledge_sources', [
            'business_id' => $business->id,
            'title' => 'Clinic Timings & Doctors',
        ]);
    }
}
