<?php

namespace Tests\Feature;

use App\Domains\AgentRuntime\Listeners\HandleWhatsAppMessageReceived;
use App\Domains\Inbox\Enums\ConversationHandlingMode;
use App\Domains\Inbox\Enums\ConversationStatus;
use App\Domains\Inbox\Enums\LeadTemperature;
use App\Domains\Inbox\Models\Contact;
use App\Domains\Inbox\Models\Conversation;
use App\Domains\Inbox\Models\ConversationNote;
use App\Domains\Inbox\Models\EscalationEvent;
use App\Domains\Inbox\Models\Message;
use App\Domains\KnowledgeHub\Enums\KnowledgeSourceType;
use App\Domains\KnowledgeHub\Models\KnowledgeSource;
use App\Domains\KnowledgeHub\Models\KnowledgeVersion;
use App\Domains\Marketplace\Enums\InstalledAgentStatus;
use App\Domains\Marketplace\Models\AgentTemplate;
use App\Domains\Marketplace\Models\InstalledAgent;
use App\Domains\WhatsApp\Events\WhatsAppMessageReceived;
use App\Domains\WhatsApp\Models\WhatsAppAccount;
use App\Domains\WhatsApp\Models\WhatsAppWebhookEvent;
use App\Enums\BusinessRole;
use App\Livewire\Auth\Register;
use App\Livewire\Inbox\TeamInbox;
use App\Livewire\Marketplace\Catalogue;
use App\Livewire\Marketplace\OnboardingWizard;
use App\Models\Business;
use App\Models\User;
use Database\Seeders\AgentTemplateSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class RealEstateLeadsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(AgentTemplateSeeder::class);
    }

    public function test_only_clinic_and_real_estate_agents_can_be_installed(): void
    {
        $owner = User::factory()->create();
        $business = Business::factory()->create(['industry' => 'Real Estate']);
        $business->users()->attach($owner->id, ['role' => BusinessRole::Owner->value]);
        $this->actingAs($owner);

        Livewire::test(Catalogue::class)
            ->assertSee('Patient Care & Scheduling Agent')
            ->assertSee('Property Lead Agent')
            ->assertDontSee('Coming soon')
            ->assertDontSee('Store Support & Order Agent');

        $this->get(route('marketplace.show', ['slug' => 'ecommerce-order-support-agent']))->assertNotFound();
        $this->get(route('marketplace.show', ['slug' => 'property-lead-agent']))->assertOk();
    }

    public function test_sign_up_only_offers_clinic_and_real_estate(): void
    {
        Livewire::test(Register::class)
            ->assertSee('Real Estate')
            ->assertDontSee('E-commerce &amp; D2C', false)
            ->set('name', 'Asha')
            ->set('email', 'asha@shop.test')
            ->set('businessName', 'Asha Store')
            ->set('industry', 'E-commerce & D2C')
            ->set('password', 'Str0ng-Passw0rd!')
            ->set('password_confirmation', 'Str0ng-Passw0rd!')
            ->call('register')
            ->assertHasErrors(['industry']);

        $this->assertGuest();
    }

    public function test_the_agent_qualifies_a_lead_then_hands_it_to_an_advisor_once_hot(): void
    {
        [$business, $agent, $account] = $this->realEstateSetup();

        Http::fake([
            'https://graph.facebook.com/*/messages' => fn () => Http::response(['messages' => [['id' => 'wamid.out.'.Str::uuid()]]]),
            'https://llm.example/v1/chat/completions' => Http::sequence()
                ->push($this->llmReply('Great choice! What is your budget, and when do you plan to buy?', [
                    'intent' => 'buy', 'property_type' => 'apartment', 'area' => 'Indiranagar', 'bedrooms' => '3 BHK',
                ]))
                ->push($this->llmReply('Green Meadows fits your budget. Would you like a site visit?', [
                    'budget' => '1.5 Cr', 'timeline' => 'in 6 months',
                ]))
                ->push($this->llmReply('Understood, that is soon.', [
                    'timeline' => 'next month',
                ])),
        ]);

        $this->sendInbound($account, 'wamid.in.1', 'I want to buy a 3 BHK apartment in Indiranagar');

        $contact = Contact::query()->sole();
        $this->assertSame(LeadTemperature::Cold, $contact->leadTemperature());
        $this->assertSame('Indiranagar', $contact->leadDetails()['area']);
        $this->assertSame(0, ConversationNote::query()->count());

        $this->sendInbound($account, 'wamid.in.2', 'Budget is 1.5 Cr, maybe in 6 months');

        $contact->refresh();
        $conversation = Conversation::query()->sole();
        $this->assertSame(LeadTemperature::Warm, $contact->leadTemperature());
        $this->assertSame('qualified', $contact->metadata['crm_stage']);
        $this->assertSame(ConversationHandlingMode::Ai, $conversation->handling_mode);
        $this->assertStringStartsWith('Warm lead: Buy · Apartment · 3 BHK · Indiranagar · Budget: 1.5 Cr', ConversationNote::query()->sole()->body);

        $this->sendInbound($account, 'wamid.in.3', 'Actually we need to move next month');

        $contact->refresh();
        $conversation->refresh();
        $this->assertSame(LeadTemperature::Hot, $contact->leadTemperature());
        $this->assertSame(ConversationHandlingMode::Human, $conversation->handling_mode);
        $this->assertSame(ConversationStatus::Pending, $conversation->status);
        $this->assertStringContainsString('Hot lead handed to Property Advisor Team', EscalationEvent::query()->sole()->reason);
        $this->assertTrue(ConversationNote::query()->where('body', 'like', 'Hot lead ready for an advisor.%')->exists());
        $this->assertStringContainsString(
            'I have shared your requirements with Property Advisor Team',
            Message::query()->where('direction', 'outbound')->latest('id')->value('body'),
        );

        Http::assertSent(function (Request $request): bool {
            if (! str_contains($request->url(), 'llm.example')) {
                return false;
            }

            $system = $request['messages'][0]['content'];

            return str_contains($system, 'Lead qualification (real estate)')
                && str_contains($system, 'Green Meadows 3 BHK')
                && str_contains($system, 'books a property SITE VISIT');
        });
    }

    public function test_clinic_agents_do_not_qualify_leads(): void
    {
        $business = Business::factory()->create(['industry' => 'Healthcare & Clinics']);
        $account = WhatsAppAccount::factory()->create(['business_id' => $business->id]);
        InstalledAgent::factory()->create([
            'business_id' => $business->id,
            'agent_template_id' => AgentTemplate::query()->where('slug', 'clinic-appointment-agent')->value('id'),
            'whatsapp_account_id' => $account->id,
            'status' => InstalledAgentStatus::Active,
        ]);
        $this->useFakeLlm();

        Http::fake([
            'https://graph.facebook.com/*/messages' => Http::response(['messages' => [['id' => 'wamid.out.1']]]),
            'https://llm.example/v1/chat/completions' => Http::response($this->llmReply('Our clinic opens at 9.', ['intent' => 'buy', 'area' => 'x', 'budget' => 'y'])),
        ]);

        $this->sendInbound($account, 'wamid.in.1', 'When do you open?');

        $this->assertNull(Contact::query()->sole()->leadTemperature());
        Http::assertSent(fn (Request $request): bool => str_contains($request->url(), 'llm.example')
            && ! str_contains($request['messages'][0]['content'], 'Lead qualification'));
    }

    public function test_hot_leads_are_not_handed_over_when_the_workspace_turned_it_off(): void
    {
        [$business, $agent, $account] = $this->realEstateSetup();
        $agent->update(['config' => array_replace_recursive($agent->config, ['permitted_actions' => ['handover_hot_leads' => false]])]);

        Http::fake([
            'https://graph.facebook.com/*/messages' => Http::response(['messages' => [['id' => 'wamid.out.1']]]),
            'https://llm.example/v1/chat/completions' => Http::response($this->llmReply('Lovely, shall I book a visit?', [
                'intent' => 'rent', 'area' => 'HSR Layout', 'budget' => '40k', 'timeline' => 'immediately',
            ])),
        ]);

        $this->sendInbound($account, 'wamid.in.1', 'Need a 2BHK on rent in HSR, 40k, immediately');

        $this->assertSame(LeadTemperature::Hot, Contact::query()->sole()->leadTemperature());
        $this->assertSame(ConversationHandlingMode::Ai, Conversation::query()->sole()->handling_mode);
    }

    public function test_site_visit_bookings_use_real_estate_wording(): void
    {
        [$business, $agent, $account] = $this->realEstateSetup();
        $tomorrow = now()->addDay()->toDateString();

        Http::fake([
            'https://graph.facebook.com/*/messages' => Http::response(['messages' => [['id' => 'wamid.out.1']]]),
            'https://llm.example/v1/chat/completions' => Http::response(['choices' => [['message' => ['content' => json_encode([
                'reply_text' => 'Booking your visit.',
                'intent' => 'booking',
                'tool_call' => ['name' => 'create_booking', 'arguments' => [
                    'patient_name' => 'Ravi', 'service_name' => 'Green Meadows', 'scheduled_date' => $tomorrow, 'scheduled_time' => '11:00',
                ]],
                'should_escalate' => false,
            ])]]]]),
        ]);

        $this->sendInbound($account, 'wamid.in.1', "Book a visit to Green Meadows tomorrow at 11, I'm Ravi");

        $reply = Message::query()->where('direction', 'outbound')->latest('id')->value('body');
        $this->assertMatchesRegularExpression('/^Site visit request APT-\w+ to Green Meadows recorded for .* pending property advisor confirmation/', $reply);
    }

    public function test_team_inbox_shows_lead_details_and_filters_hot_leads(): void
    {
        $operator = User::factory()->create();
        $business = Business::factory()->create(['industry' => 'Real Estate']);
        $business->users()->attach($operator->id, ['role' => BusinessRole::Operator->value]);

        $hot = $this->conversationWithLead($business, 'Hot Buyer', ['intent' => 'buy', 'area' => 'Indiranagar', 'budget' => '2 Cr', 'timeline' => 'this month'], 'hot');
        $this->conversationWithLead($business, 'Warm Renter', ['intent' => 'rent', 'area' => 'HSR', 'budget' => '40k'], 'warm');

        $this->actingAs($operator);

        Livewire::test(TeamInbox::class)
            ->assertSee('Hot Leads')
            ->assertSee('Hot lead')
            ->assertSee('Warm lead')
            ->set('filter', 'hot')
            ->assertSee('Hello from Hot Buyer')
            ->assertDontSee('Hello from Warm Renter')
            ->call('selectConversation', $hot->id)
            ->assertSee('Property Lead')
            ->assertSee('Indiranagar')
            ->assertSee('this month');
    }

    public function test_setup_wizard_saves_the_lead_options(): void
    {
        [$business, $agent] = $this->realEstateSetup();
        $owner = User::factory()->create();
        $business->users()->attach($owner->id, ['role' => BusinessRole::Owner->value]);
        $this->actingAs($owner);

        Livewire::test(OnboardingWizard::class, ['installedAgent' => $agent])
            ->call('goToStep', 3)
            ->assertSee('Hand hot leads to a property advisor')
            ->assertSee('Site visit slot check')
            ->set('handoverHotLeads', false)
            ->call('savePreferencesAndContinue')
            ->assertHasNoErrors();

        $config = $agent->fresh()->config;
        $this->assertTrue($config['permitted_actions']['qualify_leads']);
        $this->assertFalse($config['permitted_actions']['handover_hot_leads']);
    }

    /**
     * @return array{0: Business, 1: InstalledAgent, 2: WhatsAppAccount}
     */
    private function realEstateSetup(): array
    {
        $this->useFakeLlm();

        $business = Business::factory()->create(['name' => 'Skyline Realty', 'industry' => 'Real Estate']);
        $account = WhatsAppAccount::factory()->create(['business_id' => $business->id]);
        $agent = InstalledAgent::factory()->create([
            'business_id' => $business->id,
            'agent_template_id' => AgentTemplate::query()->where('slug', 'property-lead-agent')->value('id'),
            'whatsapp_account_id' => $account->id,
            'status' => InstalledAgentStatus::Active,
            'config' => AgentTemplateSeeder::REAL_ESTATE_DEFAULT_CONFIG,
        ]);

        $listing = KnowledgeSource::factory()->create([
            'business_id' => $business->id,
            'type' => KnowledgeSourceType::Listing,
            'title' => 'Green Meadows 3 BHK',
        ]);
        KnowledgeVersion::factory()->create([
            'knowledge_source_id' => $listing->id,
            'version' => 1,
            'content' => '3 BHK apartment in Indiranagar, 1,650 sq ft, 1.45 Cr, ready to move.',
            'is_approved' => true,
            'approved_at' => now(),
        ]);
        $agent->knowledgeSources()->attach($listing->id);

        return [$business, $agent, $account];
    }

    private function useFakeLlm(): void
    {
        config([
            'ai.driver' => 'openai',
            'ai.openai.api_key' => 'test-key',
            'ai.openai.base_url' => 'https://llm.example/v1',
        ]);
    }

    /**
     * @param  array<string, string>  $leadDetails
     * @return array<string, mixed>
     */
    private function llmReply(string $text, array $leadDetails): array
    {
        return ['choices' => [['message' => ['content' => json_encode([
            'reply_text' => $text,
            'intent' => 'general',
            'tool_call' => null,
            'should_escalate' => false,
            'lead_details' => $leadDetails,
        ])]]]];
    }

    private function sendInbound(WhatsAppAccount $account, string $messageId, string $text): void
    {
        app(HandleWhatsAppMessageReceived::class)->handle(new WhatsAppMessageReceived(
            webhookEvent: WhatsAppWebhookEvent::factory()->create(['whatsapp_account_id' => $account->id]),
            whatsappAccount: $account,
            message: ['from' => '919800011122', 'id' => $messageId, 'type' => 'text', 'text' => ['body' => $text]],
            contact: ['wa_id' => '919800011122', 'profile' => ['name' => 'Ravi']],
        ));
    }

    /**
     * @param  array<string, string>  $details
     */
    private function conversationWithLead(Business $business, string $name, array $details, string $temperature): Conversation
    {
        $contact = Contact::factory()->create([
            'business_id' => $business->id,
            'name' => $name,
            'metadata' => ['lead' => ['details' => $details, 'temperature' => $temperature]],
        ]);

        return Conversation::factory()->create([
            'business_id' => $business->id,
            'contact_id' => $contact->id,
            'last_message_preview' => "Hello from {$name}",
        ]);
    }
}
