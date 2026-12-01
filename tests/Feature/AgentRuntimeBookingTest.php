<?php

namespace Tests\Feature;

use App\Domains\AgentRuntime\Enums\TaskRunStatus;
use App\Domains\AgentRuntime\Listeners\HandleWhatsAppMessageReceived;
use App\Domains\AgentRuntime\Services\AgentOrchestrator;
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

    public function test_without_mcp_agent_acts_as_simple_faq_and_enquiry_bot(): void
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

        $turn = $orchestrator->handleTurn(
            $agent,
            'sess-simple-bot',
            'Book Dental Checkup tomorrow at 10:30 AM, my name is Riya Sharma',
            [],
            '+15551112222'
        );

        $this->assertNull($turn->verifiedExternalRef);
        $this->assertSame(0, Appointment::query()->count());
        $this->assertStringContainsString('Team Inbox', $turn->replyText);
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

        Http::fake([
            'https://generativelanguage.googleapis.com/*' => Http::sequence()
                ->push([
                    'candidates' => [[
                        'content' => [
                            'parts' => [[
                                'text' => json_encode([
                                    'reply_text' => 'Searching Knowledge Hub.',
                                    'intent' => 'faq',
                                    'tool_call' => [
                                        'name' => 'search_knowledge',
                                        'arguments' => ['query' => 'clinic hours'],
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
                                    'reply_text' => 'We are open Monday to Saturday.',
                                    'intent' => 'faq',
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
                                'reply_text' => 'Saving your enquiry details.',
                                'intent' => 'general',
                                'tool_call' => [
                                    'name' => 'save_customer_details',
                                    'arguments' => [
                                        'name' => 'Riya Sharma',
                                        'requirement' => 'Dental Checkup',
                                    ],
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
                                'reply_text' => 'Thanks Riya, our team will follow up.',
                                'intent' => 'general',
                                'tool_call' => null,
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
        $geminiTurn = app(AgentOrchestrator::class)->handleTurn($agent, 'sess-gem', 'What are your hours?');
        $this->assertSame('We are open Monday to Saturday.', $geminiTurn->replyText);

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
            'My name is Riya Sharma and I need a Dental Checkup callback',
            [],
            '+15550001234'
        );
        $this->assertSame('Thanks Riya, our team will follow up.', $chainedTurn->replyText);
        $this->assertDatabaseHas('agent_task_steps', [
            'task_run_id' => $chainedTurn->taskRunId,
            'step_key' => 'save_customer_details',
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
