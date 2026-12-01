<?php

namespace Tests\Feature;

use App\Domains\Inbox\Enums\ConversationHandlingMode;
use App\Domains\Inbox\Enums\ConversationStatus;
use App\Domains\Inbox\Enums\MessageTemplateCategory;
use App\Domains\Inbox\Enums\MetaTemplateStatus;
use App\Domains\Inbox\Models\Contact;
use App\Domains\Inbox\Models\Conversation;
use App\Domains\Inbox\Models\MessageTemplate;
use App\Domains\WhatsApp\Models\WhatsAppAccount;
use App\Enums\BusinessRole;
use App\Livewire\Inbox\TeamInbox;
use App\Livewire\Templates\MessageTemplatesManager;
use App\Models\Business;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

class MessageTemplatesTest extends TestCase
{
    use RefreshDatabase;

    public function test_templates_page_shows_only_meta_templates_and_lets_clients_create_and_request_verification(): void
    {
        Http::fake([
            'https://graph.facebook.com/*/9988776655/message_templates' => Http::response([
                'id' => 'meta_custom_1',
                'status' => 'PENDING',
                'category' => 'UTILITY',
            ]),
        ]);

        $owner = User::factory()->create();
        $business = Business::factory()->create([
            'name' => 'CarePlus Clinic',
            'industry' => 'Healthcare & Clinics',
        ]);
        $business->users()->attach($owner->id, ['role' => BusinessRole::Owner->value]);

        WhatsAppAccount::factory()->create([
            'business_id' => $business->id,
            'waba_id' => '9988776655',
        ]);

        $this->actingAs($owner);

        $this->get(route('templates.index'))
            ->assertOk()
            ->assertSee('Message Templates')
            ->assertSee('appointment_reminder')
            ->assertSee('general_follow_up')
            ->assertDontSee('Appointment Confirmed')
            ->assertDontSee('Patient Website Greeting');

        Livewire::test(MessageTemplatesManager::class)
            ->call('startCreate')
            ->set('name', 'lab_reports_ready')
            ->set('metaCategory', 'UTILITY')
            ->set('language', 'en_US')
            ->set('body', 'Hi {{1}}, your lab reports are ready at reception.')
            ->call('saveAndSubmitToMeta')
            ->assertHasNoErrors()
            ->assertSee('sent to Meta for verification');

        $created = MessageTemplate::query()
            ->where('business_id', $business->id)
            ->where('name', 'lab_reports_ready')
            ->firstOrFail();

        $this->assertSame(MessageTemplateCategory::WhatsAppTemplate, $created->category);
        $this->assertSame('UTILITY', $created->meta_category);
        $this->assertSame(MetaTemplateStatus::Pending, $created->meta_status);
        $this->assertSame('meta_custom_1', $created->meta_template_id);
        $this->assertFalse($created->is_prebuilt);

        Http::assertSent(function (Request $request): bool {
            return $request->method() === 'POST'
                && str_ends_with($request->url(), '/9988776655/message_templates')
                && $request['name'] === 'lab_reports_ready'
                && $request['components'][0]['example']['body_text'] === [['Alex']];
        });
    }

    public function test_clients_can_sync_meta_verified_templates_and_filter_by_status(): void
    {
        Http::fake([
            'https://graph.facebook.com/*/9988776655/message_templates*' => Http::response([
                'data' => [
                    [
                        'id' => 'meta_verified_1',
                        'name' => 'visit_confirmed',
                        'language' => 'en_US',
                        'status' => 'APPROVED',
                        'category' => 'UTILITY',
                        'components' => [
                            ['type' => 'BODY', 'text' => 'Hi {{1}}, your clinic visit is confirmed.'],
                        ],
                    ],
                ],
            ]),
        ]);

        $owner = User::factory()->create();
        $business = Business::factory()->create(['industry' => 'Healthcare & Clinics']);
        $business->users()->attach($owner->id, ['role' => BusinessRole::Owner->value]);
        WhatsAppAccount::factory()->create([
            'business_id' => $business->id,
            'waba_id' => '9988776655',
        ]);

        $this->actingAs($owner);

        Livewire::test(MessageTemplatesManager::class)
            ->call('syncFromMeta')
            ->assertSee('Synced 1 Meta template(s)')
            ->assertSee('visit_confirmed')
            ->set('statusFilter', 'approved')
            ->assertSee('visit_confirmed')
            ->assertDontSee('appointment_reminder');

        $synced = MessageTemplate::query()
            ->where('business_id', $business->id)
            ->where('name', 'visit_confirmed')
            ->firstOrFail();

        $this->assertSame(MetaTemplateStatus::Approved, $synced->meta_status);
        $this->assertSame('Hi {{1}}, your clinic visit is confirmed.', $synced->body);
    }

    public function test_team_inbox_can_still_use_24h_meta_templates(): void
    {
        $owner = User::factory()->create();
        $business = Business::factory()->create(['industry' => 'Real Estate']);
        $business->users()->attach($owner->id, ['role' => BusinessRole::Owner->value]);

        $contact = Contact::factory()->create([
            'business_id' => $business->id,
            'last_inbound_at' => now()->subHours(30),
        ]);
        $conversation = Conversation::factory()->create([
            'business_id' => $business->id,
            'contact_id' => $contact->id,
            'handling_mode' => ConversationHandlingMode::Ai,
            'status' => ConversationStatus::Open,
        ]);

        $template = MessageTemplate::factory()->whatsAppTemplate()->create([
            'business_id' => $business->id,
            'name' => 'site_visit_reminder',
            'meta_status' => MetaTemplateStatus::Approved,
        ]);

        $this->actingAs($owner);

        Livewire::test(TeamInbox::class)
            ->call('selectConversation', $conversation->id)
            ->call('selectWhatsAppTemplate', $template->id)
            ->assertSet('templateName', 'site_visit_reminder');
    }

    public function test_viewer_cannot_modify_message_templates(): void
    {
        $viewer = User::factory()->create();
        $business = Business::factory()->create(['industry' => 'Healthcare & Clinics']);
        $business->users()->attach($viewer->id, ['role' => BusinessRole::Viewer->value]);

        $this->actingAs($viewer);

        Livewire::test(MessageTemplatesManager::class)
            ->call('startCreate')
            ->assertForbidden();
    }
}
