<?php

namespace Tests\Feature;

use App\Domains\Inbox\Enums\MessageTemplateCategory;
use App\Domains\Inbox\Enums\MetaTemplateStatus;
use App\Domains\Inbox\Models\MessageTemplate;
use App\Domains\Inbox\Services\MetaTemplateSubmissionService;
use App\Domains\WhatsApp\Models\WhatsAppAccount;
use App\Domains\WhatsApp\Services\WhatsAppCloudClient;
use App\Enums\BusinessRole;
use App\Livewire\Templates\MessageTemplatesManager;
use App\Models\Business;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

class MetaTemplateSubmissionTest extends TestCase
{
    use RefreshDatabase;

    public function test_connecting_a_number_submits_the_industry_starter_templates_to_meta(): void
    {
        Http::fake([
            'https://graph.facebook.com/*/5550001111*' => Http::response([
                'id' => '5550001111',
                'display_phone_number' => '+91 98111 22334',
                'verified_name' => 'Sunrise Dental',
            ]),
            'https://graph.facebook.com/*/9988776655/message_templates' => Http::sequence()
                ->push(['id' => 'meta_tpl_1', 'status' => 'PENDING', 'category' => 'UTILITY'])
                ->push(['id' => 'meta_tpl_2', 'status' => 'PENDING', 'category' => 'UTILITY']),
        ]);

        $business = Business::factory()->create(['industry' => 'Healthcare & Clinics']);

        app(WhatsAppCloudClient::class)->connectManagedLine($business, '9988776655', '5550001111', 'EAA_TOKEN');

        $submitted = $business->messageTemplates()
            ->where('category', MessageTemplateCategory::WhatsAppTemplate->value)
            ->orderBy('id')
            ->get();

        $this->assertSame(['appointment_reminder', 'general_follow_up'], $submitted->pluck('name')->all());
        $this->assertTrue($submitted->every(fn (MessageTemplate $template): bool => $template->meta_status === MetaTemplateStatus::Pending));
        $this->assertSame(['meta_tpl_1', 'meta_tpl_2'], $submitted->pluck('meta_template_id')->all());
        $this->assertNotNull($submitted->first()->meta_submitted_at);

        Http::assertSent(function (Request $request): bool {
            return $request->method() === 'POST'
                && str_ends_with($request->url(), '/9988776655/message_templates')
                && $request['name'] === 'appointment_reminder'
                && $request['category'] === 'UTILITY'
                && $request['language'] === 'en_US'
                && $request['components'][0]['example']['body_text'] === [['Alex']];
        });
    }

    public function test_template_status_webhook_records_approval_and_rejection_reason(): void
    {
        config(['whatsapp.app_secret' => '']);

        $account = WhatsAppAccount::factory()->create(['waba_id' => '9988776655']);
        $template = MessageTemplate::factory()->whatsAppTemplate()->create([
            'business_id' => $account->business_id,
            'whatsapp_account_id' => $account->id,
            'meta_template_id' => 'meta_tpl_1',
            'meta_status' => MetaTemplateStatus::Pending,
        ]);

        $this->postJson(route('webhooks.whatsapp.handle'), $this->statusPayload('9988776655', 'APPROVED', 'NONE'))->assertOk();

        $template->refresh();
        $this->assertSame(MetaTemplateStatus::Approved, $template->meta_status);
        $this->assertNull($template->meta_rejection_reason);

        $this->postJson(route('webhooks.whatsapp.handle'), $this->statusPayload('9988776655', 'REJECTED', 'INVALID_FORMAT'))->assertOk();

        $template->refresh();
        $this->assertSame(MetaTemplateStatus::Rejected, $template->meta_status);
        $this->assertStringContainsString('format is invalid', (string) $template->meta_rejection_reason);
    }

    public function test_status_webhook_for_another_waba_does_not_touch_templates(): void
    {
        config(['whatsapp.app_secret' => '']);

        $account = WhatsAppAccount::factory()->create(['waba_id' => '9988776655']);
        $template = MessageTemplate::factory()->whatsAppTemplate()->create([
            'business_id' => $account->business_id,
            'whatsapp_account_id' => $account->id,
            'meta_template_id' => 'meta_tpl_1',
            'meta_status' => MetaTemplateStatus::Pending,
        ]);

        $this->postJson(route('webhooks.whatsapp.handle'), $this->statusPayload('1111111111', 'APPROVED', 'NONE'))->assertOk();

        $this->assertSame(MetaTemplateStatus::Pending, $template->fresh()->meta_status);
    }

    public function test_invalid_template_names_are_flagged_without_calling_meta(): void
    {
        Http::fake();

        $account = WhatsAppAccount::factory()->create();
        $template = MessageTemplate::factory()->whatsAppTemplate()->create([
            'business_id' => $account->business_id,
            'name' => 'Appointment Reminder',
        ]);

        $status = app(MetaTemplateSubmissionService::class)->submit($template);

        $this->assertSame(MetaTemplateStatus::Failed, $status);
        $this->assertStringContainsString('lowercase letters', (string) $template->fresh()->meta_rejection_reason);
        Http::assertNothingSent();
    }

    public function test_a_template_that_already_exists_on_meta_is_linked_instead_of_failing(): void
    {
        $account = WhatsAppAccount::factory()->create(['waba_id' => '9988776655']);
        $template = MessageTemplate::factory()->whatsAppTemplate()->create(['business_id' => $account->business_id]);

        Http::fake(function (Request $request) {
            if ($request->method() === 'POST') {
                return Http::response(['error' => ['message' => 'Content in this language already exists.', 'code' => 100]], 400);
            }

            return Http::response(['data' => [
                ['id' => 'meta_existing', 'name' => 'appointment_reminder', 'language' => 'en_US', 'status' => 'APPROVED'],
            ]]);
        });

        $status = app(MetaTemplateSubmissionService::class)->submit($template);

        $this->assertSame(MetaTemplateStatus::Approved, $status);
        $this->assertSame('meta_existing', $template->fresh()->meta_template_id);
    }

    public function test_a_rejected_template_can_be_resubmitted_from_the_templates_page(): void
    {
        Http::fake([
            'https://graph.facebook.com/*/meta_tpl_1' => Http::response(['success' => true]),
        ]);

        $owner = User::factory()->create();
        $account = WhatsAppAccount::factory()->create();
        $account->business->users()->attach($owner->id, ['role' => BusinessRole::Owner->value]);
        $template = MessageTemplate::factory()->whatsAppTemplate()->create([
            'business_id' => $account->business_id,
            'whatsapp_account_id' => $account->id,
            'meta_template_id' => 'meta_tpl_1',
            'meta_status' => MetaTemplateStatus::Rejected,
            'meta_rejection_reason' => 'The template format is invalid.',
        ]);

        $this->actingAs($owner);

        Livewire::test(MessageTemplatesManager::class)
            ->assertSee('Rejected by Meta')
            ->call('submitToMeta', $template->id)
            ->assertSee('sent to Meta');

        $template->refresh();
        $this->assertSame(MetaTemplateStatus::Pending, $template->meta_status);
        $this->assertNull($template->meta_rejection_reason);

        Http::assertSent(fn (Request $request): bool => str_ends_with($request->url(), '/meta_tpl_1')
            && $request['components'][0]['text'] === $template->body);
    }

    public function test_editing_the_wording_of_an_approved_template_asks_for_a_new_review(): void
    {
        $owner = User::factory()->create();
        $account = WhatsAppAccount::factory()->create();
        $account->business->users()->attach($owner->id, ['role' => BusinessRole::Owner->value]);
        $template = MessageTemplate::factory()->whatsAppTemplate()->create([
            'business_id' => $account->business_id,
            'whatsapp_account_id' => $account->id,
            'meta_template_id' => 'meta_tpl_1',
            'meta_status' => MetaTemplateStatus::Approved,
        ]);

        $this->actingAs($owner);

        Livewire::test(MessageTemplatesManager::class)
            ->call('startEdit', $template->id)
            ->set('body', 'Hi {{1}}, your appointment is tomorrow. Reply here to reschedule.')
            ->call('saveTemplate')
            ->assertSee('Resubmit to Meta');

        $template->refresh();
        $this->assertSame(MetaTemplateStatus::Failed, $template->meta_status);
        $this->assertSame('meta_tpl_1', $template->meta_template_id);
    }

    /**
     * @return array<string, mixed>
     */
    private function statusPayload(string $wabaId, string $event, string $reason): array
    {
        return [
            'object' => 'whatsapp_business_account',
            'entry' => [[
                'id' => $wabaId,
                'time' => now()->timestamp,
                'changes' => [[
                    'field' => 'message_template_status_update',
                    'value' => [
                        'event' => $event,
                        'message_template_id' => 'meta_tpl_1',
                        'message_template_name' => 'appointment_reminder',
                        'message_template_language' => 'en_US',
                        'reason' => $reason,
                    ],
                ]],
            ]],
        ];
    }
}
