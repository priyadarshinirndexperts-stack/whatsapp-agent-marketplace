<?php

namespace Tests\Feature;

use App\Domains\Inbox\Enums\ConversationHandlingMode;
use App\Domains\Inbox\Enums\ConversationStatus;
use App\Domains\Inbox\Enums\MessageTemplateCategory;
use App\Domains\Inbox\Models\Contact;
use App\Domains\Inbox\Models\Conversation;
use App\Domains\Inbox\Models\MessageTemplate;
use App\Domains\Integrations\Services\WebsiteIntegrationService;
use App\Enums\BusinessRole;
use App\Livewire\Inbox\TeamInbox;
use App\Livewire\Templates\MessageTemplatesManager;
use App\Models\Business;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class MessageTemplatesTest extends TestCase
{
    use RefreshDatabase;

    public function test_message_templates_library_auto_seeds_industry_prebuilt_templates_and_supports_customization(): void
    {
        $owner = User::factory()->create();
        $business = Business::factory()->create([
            'name' => 'CarePlus Clinic',
            'industry' => 'Healthcare & Clinics',
        ]);
        $business->users()->attach($owner->id, ['role' => BusinessRole::Owner->value]);

        $this->actingAs($owner);

        $this->get(route('templates.index'))
            ->assertOk()
            ->assertSee('Message Templates')
            ->assertSee('Appointment Confirmed')
            ->assertSee('appointment_reminder')
            ->assertSee('Patient Website Greeting');

        $starter = MessageTemplate::query()
            ->where('business_id', $business->id)
            ->where('name', 'Appointment Confirmed')
            ->firstOrFail();

        $this->assertTrue($starter->is_prebuilt);

        // Customize a prebuilt template and create a brand-new custom template
        Livewire::test(MessageTemplatesManager::class)
            ->call('startEdit', $starter->id)
            ->set('body', 'Confirmed! Please arrive 15 mins early with your ID.')
            ->call('saveTemplate')
            ->assertHasNoErrors()
            ->call('startCreate')
            ->set('name', 'Lab Reports Ready')
            ->set('category', MessageTemplateCategory::QuickReply->value)
            ->set('language', 'en_US')
            ->set('body', 'Your diagnostic lab reports are ready at reception.')
            ->call('saveTemplate')
            ->assertHasNoErrors();

        $this->assertSame('Confirmed! Please arrive 15 mins early with your ID.', $starter->fresh()->body);
        $this->assertDatabaseHas('message_templates', [
            'business_id' => $business->id,
            'name' => 'Lab Reports Ready',
            'is_prebuilt' => false,
        ]);

        // Apply a Widget Greeting template directly to Website Widget settings
        $greeting = MessageTemplate::query()
            ->where('business_id', $business->id)
            ->where('category', MessageTemplateCategory::WidgetGreeting->value)
            ->firstOrFail();

        Livewire::test(MessageTemplatesManager::class)
            ->call('applyWidgetGreeting', $greeting->id);

        $integration = $business->businessIntegrations()
            ->where('provider', WebsiteIntegrationService::PROVIDER_WEBSITE_API)
            ->firstOrFail();

        $this->assertSame($greeting->body, data_get($integration->settings, 'widget_greeting'));
    }

    public function test_admins_can_import_other_industry_starter_packs_and_use_templates_in_team_inbox(): void
    {
        $owner = User::factory()->create();
        $business = Business::factory()->create([
            'name' => 'Apex Multi Services',
            'industry' => 'Real Estate',
        ]);
        $business->users()->attach($owner->id, ['role' => BusinessRole::Owner->value]);

        $contact = Contact::factory()->create([
            'business_id' => $business->id,
            'last_inbound_at' => now()->subMinutes(10),
        ]);
        $conversation = Conversation::factory()->create([
            'business_id' => $business->id,
            'contact_id' => $contact->id,
            'handling_mode' => ConversationHandlingMode::Ai,
            'status' => ConversationStatus::Open,
        ]);

        $this->actingAs($owner);

        // Load starter templates and import an extra industry pack
        Livewire::test(MessageTemplatesManager::class)
            ->set('importIndustry', 'E-commerce & D2C')
            ->call('importStarterPack')
            ->assertSee('Imported 4 starter template(s) for E-commerce & D2C.');

        $quickReply = MessageTemplate::query()
            ->where('business_id', $business->id)
            ->where('name', 'Site Visit Confirmed')
            ->firstOrFail();

        Livewire::test(TeamInbox::class)
            ->call('selectConversation', $conversation->id)
            ->call('applyQuickReplyTemplate', $quickReply->id)
            ->assertSet('replyBody', $quickReply->body);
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
