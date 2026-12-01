<?php

namespace Tests\Feature;

use App\Domains\AgentRuntime\Services\CustomAgentEngine;
use App\Domains\Integrations\Enums\AppointmentStatus;
use App\Domains\Integrations\Enums\IntegrationStatus;
use App\Domains\Integrations\Enums\ToolKind;
use App\Domains\Integrations\Models\Appointment;
use App\Domains\Integrations\Models\McpConnection;
use App\Domains\Integrations\Services\McpToolSync;
use App\Domains\Marketplace\Enums\InstalledAgentStatus;
use App\Domains\Marketplace\Models\InstalledAgent;
use App\Enums\BusinessRole;
use App\Livewire\Analytics\OutcomesAnalytics;
use App\Livewire\Appointments\AppointmentsManager;
use App\Livewire\Dashboard;
use App\Models\Business;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

class WebsiteBookingSyncTest extends TestCase
{
    use RefreshDatabase;

    private const MCP_URL = 'https://clinic.example.test/mcp';

    private const CUSTOMER = '+917717324545';

    /** @var array<int, array<string, mixed>> */
    private array $modelReplies = [];

    private string $mcpToolText = '';

    protected function setUp(): void
    {
        parent::setUp();

        config(['ai.driver' => 'openai', 'ai.openai.api_key' => 'test-key', 'ai.openai.base_url' => 'https://llm.example/v1']);

        Http::fake(function (Request $request) {
            $url = $request->url();

            if (str_contains($url, 'llm.example')) {
                $message = array_shift($this->modelReplies) ?? ['content' => ''];

                return Http::response(['choices' => [['message' => $message]]]);
            }

            if ($url === self::MCP_URL) {
                if ($request['method'] === 'notifications/initialized') {
                    return Http::response('', 202);
                }

                $result = match ($request['method']) {
                    'initialize' => ['protocolVersion' => '2025-06-18', 'capabilities' => ['tools' => []]],
                    'tools/list' => ['tools' => $this->clinicTools()],
                    default => ['content' => [['type' => 'text', 'text' => $this->mcpToolText]]],
                };

                return Http::response(
                    (string) json_encode(['jsonrpc' => '2.0', 'id' => $request['id'], 'result' => $result]),
                    200,
                    ['Mcp-Session-Id' => 'session-1', 'Content-Type' => 'application/json'],
                );
            }

            return Http::response([], 404);
        });
    }

    public function test_confirmed_website_booking_creates_local_appointment_and_shows_in_appointments_page(): void
    {
        $owner = User::factory()->create();
        $business = Business::factory()->create(['industry' => 'Healthcare & Clinics', 'timezone' => 'UTC']);
        $business->users()->attach($owner->id, ['role' => BusinessRole::Owner->value]);

        $agent = InstalledAgent::factory()->create([
            'business_id' => $business->id,
            'agent_template_id' => null,
            'name' => 'CareDesk',
            'status' => InstalledAgentStatus::Active,
            'config' => ['instructions' => 'Help book clinic appointments.'],
        ]);

        $connection = McpConnection::query()->create([
            'installed_agent_id' => $agent->id,
            'url' => self::MCP_URL,
            'status' => IntegrationStatus::Connected,
        ]);
        app(McpToolSync::class)->sync($connection);
        $connection->tools()->update(['is_enabled' => true]);

        $engine = app(CustomAgentEngine::class);

        // 1. Model calls book_appointment (left at default ToolKind::Change without date/time mapping).
        $this->modelReplies[] = ['content' => 'I can book Dr. Arjun Mehta for you.', 'tool_calls' => [[
            'id' => 'call_1',
            'type' => 'function',
            'function' => ['name' => 'book_appointment', 'arguments' => json_encode([
                'doctor_id' => 2,
                'patient_name' => "John D'Souza",
                'patient_phone' => self::CUSTOMER,
                'appointment_date' => '2026-12-02',
                'time_slot' => '14:00',
                'reason' => 'cardio issues',
            ])],
        ]]];

        $ask = $engine->handleTurn($agent->fresh(), 'conv:1', 'Book Dr. Arjun Mehta tomorrow at 2pm', [], self::CUSTOMER);
        $this->assertStringContainsString('Please confirm: *Book appointment*', $ask->replyText);
        $this->assertSame(0, Appointment::query()->count());

        // 2. Customer replies YES -> website books it AND local Appointment is created.
        $this->mcpToolText = (string) json_encode([
            'message' => 'Appointment booked successfully.',
            'appointment' => [
                'id' => 5,
                'doctor_id' => 2,
                'patient_name' => "John D'Souza",
                'patient_phone' => self::CUSTOMER,
                'appointment_date' => '2026-12-02',
                'time_slot' => '14:00',
                'reason' => 'cardio issues',
                'status' => 'scheduled',
                'doctor' => ['id' => 2, 'name' => 'Dr. Arjun Mehta', 'specialty' => 'Cardiology'],
            ],
        ]);
        $this->modelReplies[] = ['content' => 'Your appointment with Dr. Arjun Mehta is confirmed for 2026-12-02 at 14:00.'];

        $done = $engine->handleTurn($agent->fresh(), 'conv:1', 'yes', [], self::CUSTOMER);
        $this->assertStringContainsString('Dr. Arjun Mehta', $done->replyText);

        $appointment = Appointment::query()->sole();
        $this->assertSame($business->id, $appointment->business_id);
        $this->assertSame($agent->id, $appointment->installed_agent_id);
        $this->assertSame("John D'Souza", $appointment->patient_name);
        $this->assertSame(self::CUSTOMER, $appointment->patient_phone);
        $this->assertSame('Dr. Arjun Mehta - cardio issues', $appointment->service_name);
        $this->assertSame('2026-12-02', $appointment->scheduled_date?->format('Y-m-d'));
        $this->assertSame('14:00', $appointment->scheduled_time);
        $this->assertSame(AppointmentStatus::Confirmed, $appointment->status);
        $this->assertSame('website_mcp', $appointment->source);

        $this->actingAs($owner);

        // Add a non-WhatsApp appointment to verify WhatsApp count tracks only WhatsApp bookings.
        Appointment::query()->create([
            'business_id' => $business->id,
            'reference_code' => 'WALK-101',
            'patient_name' => 'Walk-in Patient',
            'patient_phone' => '+919999900000',
            'service_name' => 'General Checkup',
            'scheduled_date' => '2026-12-03',
            'scheduled_time' => '10:00',
            'status' => AppointmentStatus::Confirmed,
            'source' => 'walk_in',
        ]);

        Livewire::test(AppointmentsManager::class)
            ->assertSee("John D'Souza")
            ->assertSee('Walk-in Patient')
            ->assertSee('Booked via WhatsApp (1)')
            ->set('statusFilter', 'whatsapp')
            ->assertSee("John D'Souza")
            ->assertDontSee('Walk-in Patient');

        Livewire::test(Dashboard::class)
            ->assertSee('1 booked via WhatsApp');

        Livewire::test(OutcomesAnalytics::class)
            ->assertSee('1 booked via WhatsApp');

        // 3. Updating status to cancelled on the website updates the local Appointment too.
        $this->modelReplies[] = ['content' => 'I can cancel that appointment.', 'tool_calls' => [[
            'id' => 'call_2',
            'type' => 'function',
            'function' => ['name' => 'update_appointment_status', 'arguments' => json_encode([
                'appointment_id' => 5,
                'status' => 'cancelled',
            ])],
        ]]];
        $engine->handleTurn($agent->fresh(), 'conv:1', 'Cancel appointment 5', [], self::CUSTOMER);

        $this->mcpToolText = (string) json_encode(['appointment' => ['id' => 5, 'status' => 'cancelled']]);
        $this->modelReplies[] = ['content' => 'Your appointment has been cancelled.'];
        $engine->handleTurn($agent->fresh(), 'conv:1', 'yes', [], self::CUSTOMER);

        $this->assertSame(AppointmentStatus::Cancelled, $appointment->fresh()->status);
    }

    public function test_non_booking_change_tools_do_not_create_appointments(): void
    {
        $business = Business::factory()->create(['industry' => 'Healthcare & Clinics']);
        $agent = InstalledAgent::factory()->create([
            'business_id' => $business->id,
            'agent_template_id' => null,
            'name' => 'Helper',
            'status' => InstalledAgentStatus::Active,
        ]);

        $connection = McpConnection::query()->create([
            'installed_agent_id' => $agent->id,
            'url' => self::MCP_URL,
            'status' => IntegrationStatus::Connected,
        ]);
        app(McpToolSync::class)->sync($connection);
        $connection->tools()->where('name', 'update_appointment_status')->update(['is_enabled' => true]);

        $engine = app(CustomAgentEngine::class);
        $this->modelReplies[] = ['content' => 'Shall I update it?', 'tool_calls' => [[
            'id' => 'call_1',
            'type' => 'function',
            'function' => ['name' => 'update_appointment_status', 'arguments' => json_encode(['appointment_id' => 99, 'status' => 'confirmed'])],
        ]]];
        $engine->handleTurn($agent->fresh(), 'conv:1', 'Confirm 99', [], self::CUSTOMER);

        $this->mcpToolText = 'Updated.';
        $this->modelReplies[] = ['content' => 'Done.'];
        $engine->handleTurn($agent->fresh(), 'conv:1', 'yes', [], self::CUSTOMER);

        $this->assertSame(0, Appointment::query()->count());
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function clinicTools(): array
    {
        return [
            [
                'name' => 'book_appointment',
                'description' => 'Book a clinic appointment.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'doctor_id' => ['type' => 'integer'],
                        'patient_name' => ['type' => 'string'],
                        'patient_phone' => ['type' => 'string'],
                        'appointment_date' => ['type' => 'string'],
                        'time_slot' => ['type' => 'string'],
                        'reason' => ['type' => 'string'],
                    ],
                    'required' => ['doctor_id', 'patient_name', 'patient_phone', 'appointment_date', 'time_slot'],
                ],
            ],
            [
                'name' => 'update_appointment_status',
                'description' => 'Update appointment status.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'appointment_id' => ['type' => 'integer'],
                        'status' => ['type' => 'string'],
                    ],
                    'required' => ['appointment_id', 'status'],
                ],
            ],
        ];
    }
}
