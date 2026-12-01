<?php

namespace Tests\Feature;

use App\Domains\WhatsApp\Enums\WebhookEventStatus;
use App\Domains\WhatsApp\Events\WhatsAppMessageReceived;
use App\Domains\WhatsApp\Events\WhatsAppMessageStatusUpdated;
use App\Domains\WhatsApp\Jobs\ProcessWhatsAppWebhookJob;
use App\Domains\WhatsApp\Models\WhatsAppAccount;
use App\Domains\WhatsApp\Models\WhatsAppWebhookEvent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class WhatsAppWebhookTest extends TestCase
{
    use RefreshDatabase;

    public function test_webhook_verification_succeeds_with_matching_token(): void
    {
        config(['whatsapp.verify_token' => 'secret-verify-token']);

        $response = $this->get('/api/webhooks/whatsapp?hub.mode=subscribe&hub.verify_token=secret-verify-token&hub.challenge=123456');

        $response->assertStatus(200);
        $response->assertSeeText('123456');
    }

    public function test_webhook_verification_rejects_invalid_token(): void
    {
        config(['whatsapp.verify_token' => 'secret-verify-token']);

        $response = $this->get('/api/webhooks/whatsapp?hub.mode=subscribe&hub.verify_token=wrong-token&hub.challenge=123456');

        $response->assertStatus(403);
    }

    public function test_webhook_handle_validates_signature_when_app_secret_is_configured(): void
    {
        Queue::fake();
        config(['whatsapp.app_secret' => 'test-app-secret']);

        $payload = json_encode(['object' => 'whatsapp_business_account']);
        $signature = 'sha256='.hash_hmac('sha256', (string) $payload, 'test-app-secret');

        $this->withHeaders(['X-Hub-Signature-256' => 'sha256=invalid'])
            ->postJson('/api/webhooks/whatsapp', ['object' => 'whatsapp_business_account'])
            ->assertStatus(403);

        $this->withHeaders(['X-Hub-Signature-256' => $signature])
            ->postJson('/api/webhooks/whatsapp', ['object' => 'whatsapp_business_account'])
            ->assertStatus(200)
            ->assertJson(['status' => 'received']);

        Queue::assertPushed(ProcessWhatsAppWebhookJob::class, 1);
    }

    public function test_webhook_handle_persists_event_idempotently_and_links_account(): void
    {
        Queue::fake();
        config(['whatsapp.app_secret' => '']);

        $account = WhatsAppAccount::factory()->create([
            'phone_number_id' => '109876543210',
        ]);

        $payload = [
            'object' => 'whatsapp_business_account',
            'entry' => [
                [
                    'id' => $account->waba_id,
                    'changes' => [
                        [
                            'field' => 'messages',
                            'value' => [
                                'metadata' => [
                                    'phone_number_id' => '109876543210',
                                ],
                                'messages' => [
                                    [
                                        'from' => '15550001111',
                                        'id' => 'wamid.inbound.1',
                                        'type' => 'text',
                                        'text' => ['body' => 'Hi, I need an appointment'],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ];

        $this->postJson('/api/webhooks/whatsapp', $payload)
            ->assertStatus(200)
            ->assertJson(['status' => 'received']);

        $this->postJson('/api/webhooks/whatsapp', $payload)
            ->assertStatus(200)
            ->assertJson(['status' => 'received']);

        $this->assertDatabaseCount('whatsapp_webhook_events', 1);
        $this->assertDatabaseHas('whatsapp_webhook_events', [
            'whatsapp_account_id' => $account->id,
            'phone_number_id' => '109876543210',
            'status' => WebhookEventStatus::Pending->value,
        ]);

        Queue::assertPushed(ProcessWhatsAppWebhookJob::class, 1);
    }

    public function test_process_webhook_job_dispatches_message_and_status_events(): void
    {
        Event::fake([
            WhatsAppMessageReceived::class,
            WhatsAppMessageStatusUpdated::class,
        ]);

        $account = WhatsAppAccount::factory()->create([
            'phone_number_id' => '555111222333',
        ]);

        $webhookEvent = WhatsAppWebhookEvent::factory()->create([
            'whatsapp_account_id' => $account->id,
            'phone_number_id' => '555111222333',
            'payload' => [
                'object' => 'whatsapp_business_account',
                'entry' => [
                    [
                        'changes' => [
                            [
                                'field' => 'messages',
                                'value' => [
                                    'metadata' => ['phone_number_id' => '555111222333'],
                                    'contacts' => [
                                        ['wa_id' => '15559990000', 'profile' => ['name' => 'Alex']],
                                    ],
                                    'messages' => [
                                        [
                                            'from' => '15559990000',
                                            'id' => 'wamid.msg.1',
                                            'type' => 'text',
                                            'text' => ['body' => 'Hello'],
                                        ],
                                    ],
                                    'statuses' => [
                                        [
                                            'id' => 'wamid.out.1',
                                            'status' => 'delivered',
                                        ],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ]);

        (new ProcessWhatsAppWebhookJob($webhookEvent))->handle();

        $webhookEvent->refresh();

        $this->assertSame(WebhookEventStatus::Processed, $webhookEvent->status);
        $this->assertNotNull($webhookEvent->processed_at);

        Event::assertDispatched(WhatsAppMessageReceived::class, function (WhatsAppMessageReceived $event): bool {
            return ($event->message['id'] ?? null) === 'wamid.msg.1'
                && ($event->contact['profile']['name'] ?? null) === 'Alex';
        });

        Event::assertDispatched(WhatsAppMessageStatusUpdated::class, function (WhatsAppMessageStatusUpdated $event): bool {
            return ($event->status['status'] ?? null) === 'delivered';
        });
    }
}
