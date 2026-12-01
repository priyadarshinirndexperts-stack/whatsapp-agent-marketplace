<?php

namespace Tests\Feature;

use App\Domains\AgentRuntime\Enums\TaskRunStatus;
use App\Domains\AgentRuntime\Listeners\HandleWhatsAppMessageReceived;
use App\Domains\AgentRuntime\Services\AgentOrchestrator;
use App\Domains\Inbox\Enums\ConversationHandlingMode;
use App\Domains\Inbox\Enums\ConversationStatus;
use App\Domains\Inbox\Models\Contact;
use App\Domains\Inbox\Models\Conversation;
use App\Domains\Inbox\Models\Message;
use App\Domains\Integrations\Enums\AppointmentStatus;
use App\Domains\Integrations\Models\Appointment;
use App\Domains\Marketplace\Enums\InstalledAgentStatus;
use App\Domains\Marketplace\Models\AgentTemplate;
use App\Domains\Marketplace\Models\InstalledAgent;
use App\Domains\WhatsApp\Enums\WhatsAppAccountStatus;
use App\Domains\WhatsApp\Events\WhatsAppMessageReceived;
use App\Domains\WhatsApp\Models\WhatsAppAccount;
use App\Domains\WhatsApp\Models\WhatsAppWebhookEvent;
use App\Enums\BusinessRole;
use App\Livewire\Analytics\OutcomesAnalytics;
use App\Livewire\Auth\ForgotPassword;
use App\Livewire\Auth\ResetPassword;
use App\Livewire\Inbox\TeamInbox;
use App\Livewire\Integrations\IntegrationsHub;
use App\Livewire\Profile\UserProfile;
use App\Models\Business;
use App\Models\User;
use Database\Seeders\AgentTemplateSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Password;
use Livewire\Livewire;
use Tests\TestCase;

class ProductionReadinessTest extends TestCase
{
    use RefreshDatabase;

    public function test_marketplace_seeds_six_industries_with_two_installable_and_orchestrator_handles_llm_failures_gracefully(): void
    {
        $this->seed(AgentTemplateSeeder::class);

        $this->assertDatabaseHas('agent_templates', ['industry' => 'Healthcare & Clinics', 'is_active' => true]);
        $this->assertDatabaseHas('agent_templates', ['industry' => 'Real Estate', 'is_active' => true]);
        $this->assertDatabaseHas('agent_templates', ['industry' => 'E-commerce & D2C', 'is_active' => false]);
        $this->assertDatabaseHas('agent_templates', ['industry' => 'Education & Coaching', 'is_active' => false]);
        $this->assertDatabaseHas('agent_templates', ['industry' => 'Hospitality & Travel', 'is_active' => false]);
        $this->assertDatabaseHas('agent_templates', ['industry' => 'Salons, Gyms & Local Services', 'is_active' => false]);

        // Simulate live LLM returning HTTP 500 -> graceful handover fallback instead of crashing
        config([
            'ai.driver' => 'openai',
            'ai.openai.api_key' => 'sk-test-fake',
            'ai.openai.base_url' => 'https://llm.example.test/v1',
        ]);

        Http::fake([
            'https://llm.example.test/*' => Http::response(['error' => 'upstream timeout'], 500),
        ]);

        $business = Business::factory()->create([
            'name' => 'Luxe Threads Store',
            'industry' => 'E-commerce & D2C',
        ]);
        $template = AgentTemplate::query()->where('slug', 'ecommerce-order-support-agent')->firstOrFail();
        $agent = InstalledAgent::factory()->create([
            'business_id' => $business->id,
            'agent_template_id' => $template->id,
            'status' => InstalledAgentStatus::Active,
        ]);

        $turn = app(AgentOrchestrator::class)->handleTurn($agent, 'sess-ecom-1', 'Do you have severe pain discounts?');

        $this->assertTrue($turn->escalated);
        $this->assertSame(TaskRunStatus::Escalated, $turn->taskStatus);
        $this->assertStringNotContainsString('cannot evaluate or prescribe', $turn->replyText);
        $this->assertStringContainsString('connecting you', $turn->replyText);
    }

    public function test_workspace_settings_switcher_and_password_reset_work(): void
    {
        $owner = User::factory()->create(['password' => 'OldPassword123!']);
        $first = Business::factory()->create(['name' => 'Alpha Clinic', 'industry' => 'Healthcare & Clinics']);
        $second = Business::factory()->create(['name' => 'Beta Salon', 'industry' => 'Salons, Gyms & Local Services']);

        $first->users()->attach($owner->id, ['role' => BusinessRole::Owner->value]);
        $second->users()->attach($owner->id, ['role' => BusinessRole::Owner->value]);

        $this->actingAs($owner);

        // Switch workspace
        $this->post(route('workspace.switch'), ['business_id' => $second->id])
            ->assertRedirect(route('dashboard'));
        $this->assertSame($second->id, $owner->fresh()->currentBusiness()?->id);

        // View & edit profile + workspace details + change password on My Profile page
        $this->get(route('profile.index'))
            ->assertOk()
            ->assertSee('My Profile');

        Livewire::test(UserProfile::class)
            ->set('businessName', 'Beta Studio')
            ->set('timezone', 'Asia/Kolkata')
            ->call('saveWorkspace')
            ->assertHasNoErrors()
            ->set('name', 'Dr. Priya Updated')
            ->call('saveProfile')
            ->assertHasNoErrors()
            ->set('newPassword', 'NewPassword456!')
            ->set('newPassword_confirmation', 'NewPassword456!')
            ->call('changePassword')
            ->assertHasNoErrors();

        $this->assertSame('Beta Studio', $second->fresh()->name);
        $this->assertSame('Asia/Kolkata', $second->fresh()->timezone);
        $this->assertSame('Dr. Priya Updated', $owner->fresh()->name);
        $this->assertTrue(Hash::check('NewPassword456!', $owner->fresh()->password));

        auth()->logout();

        $this->get(route('login'))
            ->assertOk()
            ->assertSee('Forgot password?')
            ->assertSee(route('password.request'));

        Livewire::test(ForgotPassword::class)
            ->set('email', $owner->email)
            ->call('sendResetLink')
            ->assertSee('password reset link');

        $token = Password::createToken($owner->fresh());

        Livewire::test(ResetPassword::class, ['token' => $token])
            ->set('email', $owner->email)
            ->set('password', 'ResetFinal789!')
            ->set('password_confirmation', 'ResetFinal789!')
            ->call('resetPassword')
            ->assertRedirect(route('login'));

        $this->assertTrue(Hash::check('ResetFinal789!', $owner->fresh()->password));
    }

    public function test_meta_401_token_error_flags_account_and_inbox_retry_recovers_message(): void
    {
        config(['ai.driver' => 'mock']);
        $this->seed(AgentTemplateSeeder::class);

        $owner = User::factory()->create();
        $business = Business::factory()->create(['name' => 'CarePlus Clinic']);
        $business->users()->attach($owner->id, ['role' => BusinessRole::Owner->value]);

        $account = WhatsAppAccount::factory()->create([
            'business_id' => $business->id,
            'phone_number_id' => '9988776655',
            'status' => WhatsAppAccountStatus::Connected,
        ]);

        $template = AgentTemplate::query()->where('slug', 'clinic-appointment-agent')->firstOrFail();
        InstalledAgent::factory()->create([
            'business_id' => $business->id,
            'agent_template_id' => $template->id,
            'whatsapp_account_id' => $account->id,
            'status' => InstalledAgentStatus::Active,
        ]);

        Http::fake([
            'https://graph.facebook.com/*' => Http::sequence()
                ->push(['error' => ['message' => 'Session expired', 'code' => 190]], 401)
                ->push(['messaging_product' => 'whatsapp', 'messages' => [['id' => 'wamid.retry.1']]], 200),
        ]);

        $event = WhatsAppWebhookEvent::factory()->create([
            'whatsapp_account_id' => $account->id,
            'phone_number_id' => '9988776655',
        ]);

        app(HandleWhatsAppMessageReceived::class)->handle(new WhatsAppMessageReceived(
            webhookEvent: $event,
            whatsappAccount: $account,
            message: ['from' => '15551234567', 'id' => 'wamid.in.401', 'type' => 'text', 'text' => ['body' => 'Hello clinic']],
            contact: ['wa_id' => '15551234567', 'profile' => ['name' => 'Karan']],
            metadata: ['phone_number_id' => '9988776655'],
        ));

        $this->assertSame(WhatsAppAccountStatus::Error, $account->fresh()->status);
        $this->assertSame('Session expired', data_get($account->fresh()->metadata, 'last_error'));

        $failedMessage = Message::query()->where('delivery_status', 'failed')->firstOrFail();

        // Simulate reconnect restoring connected state
        $account->update(['status' => WhatsAppAccountStatus::Connected]);

        $this->actingAs($owner);

        Livewire::test(TeamInbox::class)
            ->call('selectConversation', $failedMessage->conversation_id)
            ->call('retryFailedMessage', $failedMessage->id)
            ->assertSee('Message delivered to WhatsApp.');

        $this->assertSame('sent', $failedMessage->fresh()->delivery_status);
        $this->assertSame('wamid.retry.1', $failedMessage->fresh()->wamid);
    }

    public function test_widget_branding_customization_and_outcomes_analytics_render(): void
    {
        $owner = User::factory()->create();
        $business = Business::factory()->create(['name' => 'Zen Salon', 'slug' => 'zen-salon', 'industry' => 'Salons, Gyms & Local Services']);
        $business->users()->attach($owner->id, ['role' => BusinessRole::Owner->value]);

        WhatsAppAccount::factory()->create([
            'business_id' => $business->id,
            'display_phone_number' => '+1 555 222 9999',
            'status' => WhatsAppAccountStatus::Connected,
        ]);

        $this->actingAs($owner);

        Livewire::test(IntegrationsHub::class)
            ->set('widgetGreeting', 'Hi Zen Salon!')
            ->set('widgetButtonLabel', 'Book on WhatsApp')
            ->set('widgetColor', '#1d4ed8')
            ->set('widgetPosition', 'left')
            ->call('saveWebsiteSettings')
            ->assertHasNoErrors();

        $this->get(route('widget.whatsapp.js', 'zen-salon'))
            ->assertOk()
            ->assertSee('Book on WhatsApp')
            ->assertSee('#1d4ed8')
            ->assertSee('left:20px');

        $contact = Contact::factory()->create(['business_id' => $business->id]);
        Conversation::factory()->create([
            'business_id' => $business->id,
            'contact_id' => $contact->id,
            'handling_mode' => ConversationHandlingMode::Ai,
            'status' => ConversationStatus::Resolved,
        ]);
        Appointment::query()->create([
            'business_id' => $business->id,
            'reference_code' => 'APT-ZEN1',
            'patient_name' => 'Asha',
            'patient_phone' => '+15558881111',
            'service_name' => 'Hair Spa',
            'scheduled_date' => now()->addDay()->toDateString(),
            'scheduled_time' => '11:00',
            'status' => AppointmentStatus::Confirmed,
        ]);

        Livewire::test(OutcomesAnalytics::class)
            ->assertSee('Outcomes Analytics')
            ->assertSee('100%')
            ->assertSee('1 confirmed');
    }
}
