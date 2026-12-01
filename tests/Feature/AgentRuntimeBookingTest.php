<?php

namespace Tests\Feature;

use App\Domains\AgentRuntime\Enums\TaskRunStatus;
use App\Domains\AgentRuntime\Listeners\HandleWhatsAppMessageReceived;
use App\Domains\AgentRuntime\Services\AgentOrchestrator;
use App\Domains\Integrations\Enums\AppointmentStatus;
use App\Domains\Integrations\Models\Appointment;
use App\Domains\KnowledgeHub\Enums\KnowledgeSourceType;
use App\Domains\KnowledgeHub\Models\KnowledgeSource;
use App\Domains\KnowledgeHub\Models\KnowledgeVersion;
use App\Domains\Marketplace\Enums\InstalledAgentStatus;
use App\Domains\Marketplace\Models\AgentTemplate;
use App\Domains\Marketplace\Models\InstalledAgent;
use App\Domains\WhatsApp\Events\WhatsAppMessageReceived;
use App\Domains\WhatsApp\Models\WhatsAppAccount;
use App\Domains\WhatsApp\Models\WhatsAppWebhookEvent;
use App\Models\Business;
use Database\Seeders\AgentTemplateSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AgentRuntimeBookingTest extends TestCase
{
    use RefreshDatabase;

    public function test_orchestrator_answers_from_approved_knowledge_and_blocks_drafts(): void
    {
        config(['ai.driver' => 'mock']);
        $this->seed(AgentTemplateSeeder::class);

        $business = Business::factory()->create(['name' => 'CarePlus Clinic']);
        $template = AgentTemplate::query()->where('slug', 'clinic-appointment-agent')->firstOrFail();
        $agent = InstalledAgent::factory()->create([
            'business_id' => $business->id,
            'agent_template_id' => $template->id,
            'status' => InstalledAgentStatus::Active,
        ]);

        $faq = KnowledgeSource::factory()->create([
            'business_id' => $business->id,
            'type' => KnowledgeSourceType::Faq,
            'title' => 'Clinic Hours & Parking',
        ]);
        KnowledgeVersion::factory()->create([
            'knowledge_source_id' => $faq->id,
            'version' => 1,
            'content' => 'Open Mon-Sat 9 AM to 6 PM with free parking behind Building B.',
            'is_approved' => true,
        ]);
        KnowledgeVersion::factory()->draft()->create([
            'knowledge_source_id' => $faq->id,
            'version' => 2,
            'content' => 'SECRET UNAPPROVED DRAFT HOURS.',
        ]);

        $agent->knowledgeSources()->attach($faq->id);

        $orchestrator = app(AgentOrchestrator::class);
        $turn = $orchestrator->handleTurn($agent, 'sess-1', 'What are your parking and clinic hours?');

        $this->assertStringContainsString('Building B', $turn->replyText);
        $this->assertStringNotContainsString('SECRET UNAPPROVED DRAFT', $turn->replyText);
        $this->assertFalse($turn->escalated);
    }

    public function test_orchestrator_escalates_medical_advice_and_human_requests(): void
    {
        config(['ai.driver' => 'mock']);
        $this->seed(AgentTemplateSeeder::class);

        $business = Business::factory()->create();
        $template = AgentTemplate::query()->where('slug', 'clinic-appointment-agent')->firstOrFail();
        $agent = InstalledAgent::factory()->create([
            'business_id' => $business->id,
            'agent_template_id' => $template->id,
        ]);

        $orchestrator = app(AgentOrchestrator::class);

        $medicalTurn = $orchestrator->handleTurn($agent, 'sess-med', 'I have severe chest pain, what medicine should I take?');
        $this->assertTrue($medicalTurn->escalated);
        $this->assertSame(TaskRunStatus::Escalated, $medicalTurn->taskStatus);
        $this->assertStringContainsString('cannot evaluate or prescribe', $medicalTurn->replyText);

        $humanTurn = $orchestrator->handleTurn($agent, 'sess-human', 'Please let me talk to a real person');
        $this->assertTrue($humanTurn->escalated);
        $this->assertSame(TaskRunStatus::Escalated, $humanTurn->taskStatus);
    }

    public function test_orchestrator_books_verified_appointment_and_prevents_double_booking(): void
    {
        config(['ai.driver' => 'mock']);
        $this->seed(AgentTemplateSeeder::class);

        $business = Business::factory()->create();
        $template = AgentTemplate::query()->where('slug', 'clinic-appointment-agent')->firstOrFail();
        $agent = InstalledAgent::factory()->create([
            'business_id' => $business->id,
            'agent_template_id' => $template->id,
            'config' => array_merge($template->default_config, [
                'permitted_actions' => [
                    'answer_approved_faqs' => true,
                    'collect_booking_request' => true,
                    'require_staff_approval_for_confirmations' => true,
                ],
            ]),
        ]);

        $orchestrator = app(AgentOrchestrator::class);
        $tomorrow = now()->addDay()->toDateString();

        $firstTurn = $orchestrator->handleTurn(
            $agent,
            'sess-book-1',
            "Book Dental Checkup on {$tomorrow} at 10:30 AM, my name is Riya Sharma",
            [],
            '+15551112222'
        );

        $this->assertNotNull($firstTurn->verifiedExternalRef);
        $this->assertStringStartsWith('APT-', $firstTurn->verifiedExternalRef);
        $this->assertSame(TaskRunStatus::PendingApproval, $firstTurn->taskStatus);

        $appointment = Appointment::query()
            ->where('business_id', $business->id)
            ->where('reference_code', $firstTurn->verifiedExternalRef)
            ->firstOrFail();

        $this->assertSame('Riya Sharma', $appointment->patient_name);
        $this->assertSame($tomorrow, $appointment->scheduled_date->toDateString());
        $this->assertSame('10:30', $appointment->scheduled_time);
        $this->assertSame(AppointmentStatus::PendingApproval, $appointment->status);

        // Second patient trying the exact same slot must be rejected cleanly
        $secondTurn = $orchestrator->handleTurn(
            $agent,
            'sess-book-2',
            "Book Dental Checkup on {$tomorrow} at 10:30 AM, my name is Aman Verma",
            [],
            '+15553334444'
        );

        $this->assertNull($secondTurn->verifiedExternalRef);
        $this->assertStringContainsString('already booked', $secondTurn->replyText);
        $this->assertStringContainsString('Open slots on', $secondTurn->replyText);
        $this->assertSame(1, Appointment::query()->where('business_id', $business->id)->count());

        // A time between bookable slots (10:45) is refused with the open times
        $overlapTurn = $orchestrator->handleTurn(
            $agent,
            'sess-book-overlap',
            "Book Dental Checkup on {$tomorrow} at 10:45 AM, my name is Priya Nair",
            [],
            '+15556667777'
        );
        $this->assertNull($overlapTurn->verifiedExternalRef);
        $this->assertStringContainsString('10:45 is not a bookable time', $overlapTurn->replyText);

        // Following up in the conflicted session with an open time (11:30 AM) books immediately without re-asking details
        $recoveryTurn = $orchestrator->handleTurn(
            $agent,
            'sess-book-2',
            'Please try 11:30 AM instead',
            [],
            '+15553334444'
        );
        $this->assertNotNull($recoveryTurn->verifiedExternalRef);
        $this->assertStringStartsWith('APT-', $recoveryTurn->verifiedExternalRef);
        $this->assertDatabaseHas('appointments', [
            'reference_code' => $recoveryTurn->verifiedExternalRef,
            'patient_name' => 'Aman Verma',
            'scheduled_time' => '11:30',
            'duration_minutes' => 30,
        ]);

        // Cancelling the 10:30 booking frees the slot again
        $appointment->update(['status' => AppointmentStatus::Cancelled]);
        $rebookTurn = $orchestrator->handleTurn(
            $agent,
            'sess-book-reopen',
            "Book Dental Checkup on {$tomorrow} at 10:30 AM, my name is Neha Kapoor",
            [],
            '+15559998888'
        );
        $this->assertNotNull($rebookTurn->verifiedExternalRef);
    }

    public function test_gemini_and_openai_drivers_parse_structured_decisions(): void
    {
        $this->seed(AgentTemplateSeeder::class);
        $business = Business::factory()->create();
        $template = AgentTemplate::query()->where('slug', 'clinic-appointment-agent')->firstOrFail();
        $agent = InstalledAgent::factory()->create([
            'business_id' => $business->id,
            'agent_template_id' => $template->id,
        ]);

        $tomorrow = now()->addDay()->toDateString();

        Http::fake([
            'https://generativelanguage.googleapis.com/*' => Http::sequence()
                ->push([
                    'candidates' => [[
                        'content' => [
                            'parts' => [[
                                'text' => json_encode([
                                    'reply_text' => 'Checking available slots.',
                                    'intent' => 'booking',
                                    'tool_call' => [
                                        'name' => 'check_availability',
                                        'arguments' => ['scheduled_date' => $tomorrow],
                                    ],
                                    'should_escalate' => false,
                                    'escalation_reason' => null,
                                ]),
                            ]],
                        ],
                    ]],
                ], 200)
                ->push([
                    'candidates' => [[
                        'content' => [
                            'parts' => [[
                                'text' => json_encode([
                                    'reply_text' => "Available slots on {$tomorrow}: 09:30, 10:30, 11:30.",
                                    'intent' => 'booking',
                                    'tool_call' => null,
                                    'should_escalate' => false,
                                    'escalation_reason' => null,
                                ]),
                            ]],
                        ],
                    ]],
                ], 200),
            'https://api.openai.com/*' => Http::sequence()
                ->push([
                    'choices' => [[
                        'message' => [
                            'content' => json_encode([
                                'reply_text' => 'We are open Monday to Saturday.',
                                'intent' => 'faq',
                                'tool_call' => null,
                                'should_escalate' => false,
                                'escalation_reason' => null,
                            ]),
                        ],
                    ]],
                ], 200)
                ->push([
                    'choices' => [[
                        'message' => [
                            'content' => json_encode([
                                'reply_text' => 'Checking slots first.',
                                'intent' => 'booking',
                                'tool_call' => [
                                    'name' => 'check_availability',
                                    'arguments' => ['scheduled_date' => $tomorrow],
                                ],
                                'should_escalate' => false,
                                'escalation_reason' => null,
                            ]),
                        ],
                    ]],
                ], 200)
                ->push([
                    'choices' => [[
                        'message' => [
                            'content' => json_encode([
                                'reply_text' => 'Booking your slot now.',
                                'intent' => 'booking',
                                'tool_call' => [
                                    'name' => 'create_booking',
                                    'arguments' => [
                                        'patient_name' => 'Riya Sharma',
                                        'service_name' => 'Dental Checkup',
                                        'scheduled_date' => $tomorrow,
                                        'scheduled_time' => '10:30 AM',
                                    ],
                                ],
                                'should_escalate' => false,
                                'escalation_reason' => null,
                            ]),
                        ],
                    ]],
                ], 200),
        ]);

        config([
            'ai.driver' => 'gemini',
            'ai.gemini.api_key' => 'test-gemini-key',
            'ai.gemini.base_url' => 'https://generativelanguage.googleapis.com/v1beta',
        ]);
        $geminiTurn = app(AgentOrchestrator::class)->handleTurn($agent, 'sess-gem', 'Any slots tomorrow?');
        $this->assertStringContainsString("Available slots on {$tomorrow}", $geminiTurn->replyText);

        config([
            'ai.driver' => 'openai',
            'ai.openai.api_key' => 'test-openai-key',
            'ai.openai.base_url' => 'https://api.openai.com/v1',
        ]);
        $openAiTurn = app(AgentOrchestrator::class)->handleTurn($agent, 'sess-oai', 'Are you open?');
        $this->assertSame('We are open Monday to Saturday.', $openAiTurn->replyText);

        $chainedTurn = app(AgentOrchestrator::class)->handleTurn(
            $agent,
            'sess-oai-chain',
            "Book Dental Checkup on {$tomorrow} at 10:30 AM for Riya Sharma",
            [],
            '+15550001234'
        );
        $this->assertNotNull($chainedTurn->verifiedExternalRef);
        $this->assertStringStartsWith('APT-', $chainedTurn->verifiedExternalRef);
        $this->assertDatabaseHas('appointments', [
            'reference_code' => $chainedTurn->verifiedExternalRef,
            'scheduled_time' => '10:30',
        ]);
    }

    public function test_inbound_whatsapp_message_event_triggers_active_agent_reply(): void
    {
        config(['ai.driver' => 'mock']);
        $this->seed(AgentTemplateSeeder::class);

        Http::fake([
            'https://graph.facebook.com/*/messages' => Http::response([
                'messaging_product' => 'whatsapp',
                'messages' => [['id' => 'wamid.reply.1']],
            ], 200),
        ]);

        $business = Business::factory()->create();
        $account = WhatsAppAccount::factory()->create(['business_id' => $business->id]);
        $template = AgentTemplate::query()->where('slug', 'clinic-appointment-agent')->firstOrFail();

        $agent = InstalledAgent::factory()->create([
            'business_id' => $business->id,
            'agent_template_id' => $template->id,
            'whatsapp_account_id' => $account->id,
            'status' => InstalledAgentStatus::Active,
        ]);

        $webhookEvent = WhatsAppWebhookEvent::factory()->create(['whatsapp_account_id' => $account->id]);

        $event = new WhatsAppMessageReceived(
            webhookEvent: $webhookEvent,
            whatsappAccount: $account,
            message: [
                'from' => '15558889999',
                'id' => 'wamid.in.1',
                'type' => 'text',
                'text' => ['body' => 'Hi, I need a human receptionist'],
            ],
        );

        app(HandleWhatsAppMessageReceived::class)->handle($event);

        Http::assertSent(function ($request): bool {
            return $request->method() === 'POST'
                && ($request['to'] ?? null) === '15558889999'
                && str_contains((string) ($request['text']['body'] ?? ''), 'routing this conversation');
        });

        $this->assertDatabaseHas('agent_task_runs', [
            'installed_agent_id' => $agent->id,
            'status' => TaskRunStatus::Escalated->value,
        ]);
    }
}
