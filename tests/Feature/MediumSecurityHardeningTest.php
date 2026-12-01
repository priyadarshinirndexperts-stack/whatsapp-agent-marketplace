<?php

namespace Tests\Feature;

use App\Domains\AgentRuntime\Services\McpToolRunner;
use App\Domains\Integrations\Enums\IntegrationStatus;
use App\Domains\Integrations\Enums\ToolKind;
use App\Domains\Integrations\Models\AgentTool;
use App\Domains\Integrations\Models\McpConnection;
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

    public function test_ai_mcp_bookings_use_the_customers_own_whatsapp_number(): void
    {
        $business = Business::factory()->create(['industry' => 'Real Estate']);
        $agent = InstalledAgent::factory()->create([
            'business_id' => $business->id,
            'agent_template_id' => AgentTemplate::factory()->create()->id,
            'status' => InstalledAgentStatus::Active,
        ]);

        $connection = McpConnection::query()->create([
            'installed_agent_id' => $agent->id,
            'url' => 'https://example.test/mcp',
            'status' => IntegrationStatus::Connected,
        ]);

        $tool = AgentTool::query()->create([
            'mcp_connection_id' => $connection->id,
            'name' => 'book_visit',
            'description' => 'Book a site visit',
            'input_schema' => [
                'type' => 'object',
                'properties' => [
                    'patient_name' => ['type' => 'string'],
                    'patient_phone' => ['type' => 'string'],
                    'service_name' => ['type' => 'string'],
                ],
                'required' => ['patient_name', 'patient_phone'],
            ],
            'schema_hash' => 'hash-book-visit',
            'kind' => ToolKind::Booking,
            'is_enabled' => true,
        ]);

        $prepared = app(McpToolRunner::class)->prepareArguments($tool, [
            'patient_name' => 'Ravi Kumar',
            'patient_phone' => '+1 999 888 7777',
            'service_name' => 'Green Meadows',
        ], '+15551234567');

        $this->assertSame('+15551234567', $prepared['arguments']['patient_phone']);
        $this->assertSame([], $prepared['missing']);
    }
}
