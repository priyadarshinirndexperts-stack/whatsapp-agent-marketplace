<?php

namespace Tests\Feature;

use App\Domains\KnowledgeHub\Enums\KnowledgeSourceType;
use App\Domains\KnowledgeHub\Models\KnowledgeSource;
use App\Domains\KnowledgeHub\Models\KnowledgeVersion;
use App\Domains\Marketplace\Enums\InstalledAgentStatus;
use App\Domains\Marketplace\Models\AgentTemplate;
use App\Domains\Marketplace\Models\InstalledAgent;
use App\Domains\WhatsApp\Enums\WhatsAppAccountStatus;
use App\Domains\WhatsApp\Models\WhatsAppAccount;
use App\Enums\BusinessRole;
use App\Livewire\Marketplace\AgentDetail;
use App\Livewire\Marketplace\Catalogue;
use App\Livewire\Marketplace\InstalledAgentsDashboard;
use App\Livewire\Marketplace\OnboardingWizard;
use App\Models\Business;
use App\Models\User;
use Database\Seeders\AgentTemplateSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class MarketplaceOnboardingTest extends TestCase
{
    use RefreshDatabase;

    public function test_marketplace_catalogue_displays_and_filters_seeded_agents(): void
    {
        $this->seed(AgentTemplateSeeder::class);

        $user = User::factory()->create();
        $business = Business::factory()->create();
        $business->users()->attach($user->id, ['role' => BusinessRole::Owner->value]);

        $this->actingAs($user);

        Livewire::test(Catalogue::class)
            ->assertSee('Patient Care & Scheduling Agent')
            ->assertSee('Property Lead Agent')
            ->assertDontSee('Clinic Information Agent')
            ->assertDontSee('Patient Enquiry Agent')
            ->set('industry', 'Healthcare & Clinics')
            ->assertSee('Patient Care & Scheduling Agent')
            ->assertDontSee('Property Lead Agent')
            ->set('search', 'Scheduling')
            ->assertSee('Patient Care & Scheduling Agent')
            ->set('search', 'Property')
            ->assertDontSee('Patient Care & Scheduling Agent');
    }

    public function test_owner_can_install_agent_and_operator_cannot(): void
    {
        $this->seed(AgentTemplateSeeder::class);
        $template = AgentTemplate::query()->where('slug', 'clinic-appointment-agent')->firstOrFail();

        $owner = User::factory()->create();
        $operator = User::factory()->create();
        $business = Business::factory()->create();
        $business->users()->attach($owner->id, ['role' => BusinessRole::Owner->value]);
        $business->users()->attach($operator->id, ['role' => BusinessRole::Operator->value]);

        $this->actingAs($operator);
        Livewire::test(AgentDetail::class, ['slug' => $template->slug])
            ->call('installAgent')
            ->assertForbidden();

        $this->actingAs($owner);
        Livewire::test(AgentDetail::class, ['slug' => $template->slug])
            ->assertSee('Supported Tasks')
            ->assertSee('Limitations')
            ->call('installAgent')
            ->assertRedirect();

        $this->assertDatabaseHas('installed_agents', [
            'business_id' => $business->id,
            'agent_template_id' => $template->id,
            'status' => InstalledAgentStatus::Draft->value,
        ]);
    }

    public function test_onboarding_wizard_blocks_activation_until_channel_and_required_knowledge_exist(): void
    {
        $this->seed(AgentTemplateSeeder::class);
        $template = AgentTemplate::query()->where('slug', 'clinic-appointment-agent')->firstOrFail();

        $owner = User::factory()->create();
        $business = Business::factory()->create();
        $business->users()->attach($owner->id, ['role' => BusinessRole::Owner->value]);

        $installed = InstalledAgent::factory()->create([
            'business_id' => $business->id,
            'agent_template_id' => $template->id,
            'whatsapp_account_id' => null,
            'status' => InstalledAgentStatus::Draft,
        ]);

        $this->actingAs($owner);

        // Missing WhatsApp channel blocks activation
        Livewire::test(OnboardingWizard::class, ['installedAgent' => $installed])
            ->call('activateAgent')
            ->assertSee('connect a verified WhatsApp channel');

        $installed->refresh();
        $this->assertSame(InstalledAgentStatus::Draft, $installed->status);

        // Attach connected WhatsApp line, but still missing required service & policy knowledge
        $account = WhatsAppAccount::factory()->create([
            'business_id' => $business->id,
            'status' => WhatsAppAccountStatus::Connected,
        ]);

        Livewire::test(OnboardingWizard::class, ['installedAgent' => $installed])
            ->set('whatsappAccountId', $account->id)
            ->call('saveChannelAndContinue')
            ->call('activateAgent')
            ->assertSee('Service / Pricing');

        // Add the template's required approved knowledge directly in onboarding
        $this->assertSame(['service', 'policy', 'faq'], $template->required_knowledge);

        Livewire::test(OnboardingWizard::class, ['installedAgent' => $installed])
            ->set('quickType', 'service')
            ->set('quickTitle', 'General Consultation')
            ->set('quickContent', 'General checkup with Dr. Mehta costs $40 and lasts 20 minutes.')
            ->call('addQuickKnowledge')
            ->set('quickType', 'policy')
            ->set('quickTitle', 'Clinic Booking Hours')
            ->set('quickContent', 'Open Monday to Saturday 9:00 AM to 6:00 PM. Arrive 10 minutes early.')
            ->call('addQuickKnowledge')
            ->call('activateAgent')
            ->assertSee('FAQ')
            ->set('quickType', 'faq')
            ->set('quickTitle', 'Do I need to fast before a checkup?')
            ->set('quickContent', 'No fasting is needed for a general checkup unless your doctor asks for blood tests.')
            ->call('addQuickKnowledge')
            ->set('agentName', 'Demo Clinic Front-Desk Assistant')
            ->set('tone', 'warm_empathetic')
            ->set('qualificationQuestionsText', "Patient full name\nPreferred time")
            ->set('capturePatientEnquiries', false)
            ->call('savePreferencesAndContinue')
            ->call('activateAgent')
            ->assertRedirect(route('agents.index'));

        $installed->refresh();
        $this->assertSame(InstalledAgentStatus::Active, $installed->status);
        $this->assertSame('Demo Clinic Front-Desk Assistant', $installed->name);
        $this->assertFalse((bool) data_get($installed->config, 'permitted_actions.capture_patient_enquiries'));
        $this->assertNotNull($installed->activated_at);
    }

    public function test_installed_agents_dashboard_can_pause_and_reactivate_and_isolates_tenants(): void
    {
        $this->seed(AgentTemplateSeeder::class);
        $template = AgentTemplate::query()->where('slug', 'clinic-appointment-agent')->firstOrFail();

        $owner = User::factory()->create();
        $business = Business::factory()->create();
        $business->users()->attach($owner->id, ['role' => BusinessRole::Owner->value]);

        $otherBusiness = Business::factory()->create();
        $otherAgent = InstalledAgent::factory()->create([
            'business_id' => $otherBusiness->id,
            'agent_template_id' => $template->id,
        ]);

        $account = WhatsAppAccount::factory()->create([
            'business_id' => $business->id,
            'status' => WhatsAppAccountStatus::Connected,
        ]);

        $agent = InstalledAgent::factory()->create([
            'business_id' => $business->id,
            'agent_template_id' => $template->id,
            'whatsapp_account_id' => $account->id,
            'status' => InstalledAgentStatus::Active,
        ]);

        foreach ([KnowledgeSourceType::Service, KnowledgeSourceType::Policy, KnowledgeSourceType::Faq] as $type) {
            $source = KnowledgeSource::factory()->create([
                'business_id' => $business->id,
                'type' => $type,
            ]);
            KnowledgeVersion::factory()->create([
                'knowledge_source_id' => $source->id,
                'is_approved' => true,
            ]);
            $agent->knowledgeSources()->attach($source->id);
        }

        $this->actingAs($owner);

        // Tenant isolation: cannot open another business's onboarding wizard
        $this->get(route('agents.onboarding', ['installedAgent' => $otherAgent->id]))
            ->assertNotFound();

        Livewire::test(InstalledAgentsDashboard::class)
            ->call('pause', $agent->id)
            ->assertSee('has been paused');

        $this->assertSame(InstalledAgentStatus::Paused, $agent->fresh()->status);

        Livewire::test(InstalledAgentsDashboard::class)
            ->call('activate', $agent->id)
            ->assertSee('is now active');

        $this->assertSame(InstalledAgentStatus::Active, $agent->fresh()->status);
    }

    public function test_installed_agent_shows_uninstall_button_in_catalogue_and_detail_page(): void
    {
        $this->seed(AgentTemplateSeeder::class);
        $template = AgentTemplate::query()->where('slug', 'clinic-appointment-agent')->firstOrFail();

        $owner = User::factory()->create();
        $operator = User::factory()->create();
        $business = Business::factory()->create();
        $business->users()->attach($owner->id, ['role' => BusinessRole::Owner->value]);
        $business->users()->attach($operator->id, ['role' => BusinessRole::Operator->value]);

        $installed = InstalledAgent::factory()->create([
            'business_id' => $business->id,
            'agent_template_id' => $template->id,
        ]);

        $this->actingAs($operator);
        Livewire::test(Catalogue::class)
            ->assertDontSee('Uninstall')
            ->call('uninstall', $template->id)
            ->assertForbidden();

        $this->actingAs($owner);
        Livewire::test(Catalogue::class)
            ->assertSee('Uninstall')
            ->call('uninstall', $template->id)
            ->assertSee('uninstalled from workspace');

        $this->assertDatabaseMissing('installed_agents', ['id' => $installed->id]);

        $second = InstalledAgent::factory()->create([
            'business_id' => $business->id,
            'agent_template_id' => $template->id,
        ]);

        Livewire::test(AgentDetail::class, ['slug' => $template->slug])
            ->assertSee('Uninstall')
            ->call('uninstallAgent')
            ->assertSee('uninstalled from workspace');

        $this->assertDatabaseMissing('installed_agents', ['id' => $second->id]);
    }
}
