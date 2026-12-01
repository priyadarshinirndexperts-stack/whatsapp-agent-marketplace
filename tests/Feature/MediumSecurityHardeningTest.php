<?php

namespace Tests\Feature;

use App\Domains\AgentRuntime\Services\AgentOrchestrator;
use App\Domains\Integrations\Models\Appointment;
use App\Domains\Marketplace\Enums\InstalledAgentStatus;
use App\Domains\Marketplace\Models\AgentTemplate;
use App\Domains\Marketplace\Models\InstalledAgent;
use App\Domains\WhatsApp\Exceptions\WhatsAppConnectionException;
use App\Domains\WhatsApp\Models\WhatsAppWebhookEvent;
use App\Domains\WhatsApp\Services\WhatsAppCloudClient;
use App\Models\Business;
use App\Providers\AppServiceProvider;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use PDOException;
use Tests\TestCase;

class MediumSecurityHardeningTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        TrustProxies::flushState();

        parent::tearDown();
    }

    public function test_messages_written_for_users_are_shown_when_connecting_whatsapp(): void
    {
        $message = app(WhatsAppCloudClient::class)->describeConnectionError(
            new WhatsAppConnectionException('This WhatsApp number is already connected to another workspace.')
        );

        $this->assertSame('This WhatsApp number is already connected to another workspace.', $message);
    }

    public function test_meta_error_text_is_shown_when_connecting_whatsapp(): void
    {
        Http::fake(['*' => Http::response(['error' => ['message' => 'Invalid OAuth access token.', 'code' => 190]], 401)]);

        $message = app(WhatsAppCloudClient::class)->describeConnectionError(
            rescue(fn () => Http::get('https://graph.facebook.com/v22.0/me')->throw(), fn ($exception) => $exception, false)
        );

        $this->assertSame('Meta could not connect this number: Invalid OAuth access token.', $message);
    }

    public function test_internal_errors_are_hidden_when_connecting_whatsapp(): void
    {
        $databaseError = new QueryException(
            'mysql',
            'select * from whatsapp_accounts where phone_number_id = ?',
            ['123'],
            new PDOException('SQLSTATE[HY000] [2002] Connection refused at 10.0.0.5'),
        );

        $message = app(WhatsAppCloudClient::class)->describeConnectionError($databaseError);

        $this->assertStringStartsWith('We could not connect your WhatsApp number.', $message);
        $this->assertStringNotContainsString('SQLSTATE', $message);
        $this->assertStringNotContainsString('10.0.0.5', $message);
    }

    public function test_forwarded_ip_headers_are_ignored_unless_the_proxy_is_trusted(): void
    {
        Route::get('/__client-ip', fn () => request()->ip());

        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.10'])
            ->withHeader('X-Forwarded-For', '198.51.100.99')
            ->get('/__client-ip')
            ->assertSeeText('203.0.113.10');

        config(['app.trusted_proxies' => '203.0.113.10']);
        (new AppServiceProvider($this->app))->boot();

        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.10'])
            ->withHeader('X-Forwarded-For', '198.51.100.99')
            ->get('/__client-ip')
            ->assertSeeText('198.51.100.99');

        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.50'])
            ->withHeader('X-Forwarded-For', '198.51.100.99')
            ->get('/__client-ip')
            ->assertSeeText('192.0.2.50');
    }

    public function test_old_webhook_payloads_are_deleted_after_the_retention_period(): void
    {
        config(['whatsapp.webhook_retention_days' => 30]);

        $oldEvent = WhatsAppWebhookEvent::factory()->create(['created_at' => now()->subDays(31)]);
        $recentEvent = WhatsAppWebhookEvent::factory()->create(['created_at' => now()->subDays(29)]);

        $this->artisan('model:prune', ['--model' => [WhatsAppWebhookEvent::class]])->assertSuccessful();

        $this->assertModelMissing($oldEvent);
        $this->assertModelExists($recentEvent);
    }

    public function test_ai_bookings_use_the_customers_own_whatsapp_number(): void
    {
        config([
            'ai.driver' => 'openai',
            'ai.openai.api_key' => 'test-key',
            'ai.openai.base_url' => 'https://llm.example/v1',
        ]);

        $tomorrow = now()->addDay()->toDateString();

        Http::fake([
            'https://llm.example/v1/chat/completions' => Http::response(['choices' => [['message' => ['content' => json_encode([
                'reply_text' => 'Booking that for you now.',
                'intent' => 'booking',
                'tool_call' => [
                    'name' => 'create_booking',
                    'arguments' => [
                        'patient_name' => 'Ravi Kumar',
                        'patient_phone' => '+1 999 888 7777',
                        'service_name' => 'Dental Checkup',
                        'scheduled_date' => $tomorrow,
                        'scheduled_time' => '10:00',
                    ],
                ],
                'should_escalate' => false,
            ])]]]]),
        ]);

        $business = Business::factory()->create(['industry' => 'Real Estate']);
        $agent = InstalledAgent::factory()->create([
            'business_id' => $business->id,
            'agent_template_id' => AgentTemplate::factory()->create()->id,
            'status' => InstalledAgentStatus::Active,
        ]);

        app(AgentOrchestrator::class)->handleTurn(
            agent: $agent,
            sessionId: 'conv:1',
            userMessage: 'Book a Dental Checkup tomorrow at 10:00 for Ravi Kumar, his number is +1 999 888 7777',
            contactPhone: '+15551234567',
        );

        $appointment = Appointment::query()->sole();
        $this->assertSame('+15551234567', $appointment->patient_phone);
        $this->assertStringContainsString('+1 999 888 7777', (string) $appointment->notes);

        Http::assertSent(fn (Request $request): bool => str_contains($request->url(), 'llm.example'));
    }
}
