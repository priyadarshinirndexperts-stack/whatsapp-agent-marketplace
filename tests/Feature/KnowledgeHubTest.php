<?php

namespace Tests\Feature;

use App\Domains\KnowledgeHub\Enums\KnowledgeAlertType;
use App\Domains\KnowledgeHub\Enums\KnowledgeSourceType;
use App\Domains\KnowledgeHub\Models\KnowledgeSource;
use App\Domains\KnowledgeHub\Models\KnowledgeVersion;
use App\Domains\KnowledgeHub\Services\KnowledgeAuditService;
use App\Domains\KnowledgeHub\Services\KnowledgeRetriever;
use App\Domains\Marketplace\Models\AgentTemplate;
use App\Domains\Marketplace\Models\InstalledAgent;
use App\Enums\BusinessRole;
use App\Livewire\KnowledgeHub\KnowledgeManager;
use App\Models\Business;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Livewire\Livewire;
use Tests\TestCase;

class KnowledgeHubTest extends TestCase
{
    use RefreshDatabase;

    public function test_knowledge_versioning_keeps_drafts_hidden_from_retriever_until_approved(): void
    {
        $owner = User::factory()->create();
        $business = Business::factory()->create();
        $business->users()->attach($owner->id, ['role' => BusinessRole::Owner->value]);

        $template = AgentTemplate::factory()->create([
            'required_knowledge' => ['faq'],
        ]);

        $agent = InstalledAgent::factory()->create([
            'business_id' => $business->id,
            'agent_template_id' => $template->id,
        ]);

        $this->actingAs($owner);

        // Create initial approved FAQ (v1)
        Livewire::test(KnowledgeManager::class)
            ->set('type', 'faq')
            ->set('title', 'Clinic Parking Info')
            ->set('content', 'Free parking is available behind Building A.')
            ->set('approveImmediately', true)
            ->call('saveSource')
            ->assertHasNoErrors();

        $source = KnowledgeSource::query()->where('business_id', $business->id)->firstOrFail();
        $agent->knowledgeSources()->syncWithoutDetaching([$source->id]);

        $retriever = app(KnowledgeRetriever::class);
        $entries = $retriever->approvedForAgent($agent);

        $this->assertCount(1, $entries);
        $this->assertSame(1, $entries->first()['version']);
        $this->assertSame('Free parking is available behind Building A.', $entries->first()['content']);

        // Save v2 as unapproved draft: retriever must continue serving v1
        Livewire::test(KnowledgeManager::class)
            ->call('startEditing', $source->id)
            ->set('content', 'Parking moved to Basement Level 2.')
            ->set('approveImmediately', false)
            ->call('saveSource')
            ->assertHasNoErrors();

        $entriesAfterDraft = $retriever->approvedForAgent($agent);
        $this->assertSame(1, $entriesAfterDraft->first()['version']);
        $this->assertSame('Free parking is available behind Building A.', $entriesAfterDraft->first()['content']);

        // Approve v2: retriever now serves v2
        $v2 = $source->versions()->where('version', 2)->firstOrFail();

        Livewire::test(KnowledgeManager::class)
            ->call('approveVersion', $v2->id)
            ->assertSee('Version 2 approved');

        $entriesAfterApproval = $retriever->approvedForAgent($agent);
        $this->assertSame(2, $entriesAfterApproval->first()['version']);
        $this->assertSame('Parking moved to Basement Level 2.', $entriesAfterApproval->first()['content']);
    }

    public function test_audit_service_detects_and_resolves_missing_outdated_and_conflict_alerts(): void
    {
        $business = Business::factory()->create();
        $template = AgentTemplate::factory()->create([
            'required_knowledge' => ['service', 'policy'],
        ]);
        $agent = InstalledAgent::factory()->create([
            'business_id' => $business->id,
            'agent_template_id' => $template->id,
            'name' => 'Clinic Appointment Agent',
        ]);

        // Stale entry (>90 days old) + duplicate title entries
        $staleService = KnowledgeSource::factory()->create([
            'business_id' => $business->id,
            'type' => KnowledgeSourceType::Service,
            'title' => 'Consultation Fees',
            'last_verified_at' => now()->subDays(120),
        ]);
        KnowledgeVersion::factory()->create([
            'knowledge_source_id' => $staleService->id,
            'is_approved' => true,
        ]);

        $duplicateService = KnowledgeSource::factory()->create([
            'business_id' => $business->id,
            'type' => KnowledgeSourceType::Service,
            'title' => 'Consultation Fees',
            'last_verified_at' => now(),
        ]);
        KnowledgeVersion::factory()->create([
            'knowledge_source_id' => $duplicateService->id,
            'is_approved' => true,
        ]);

        $agent->knowledgeSources()->attach($staleService->id);

        $audit = app(KnowledgeAuditService::class);
        $audit->auditBusiness($business);

        $openTypes = $business->knowledgeAlerts()
            ->whereNull('resolved_at')
            ->pluck('type')
            ->map(fn (KnowledgeAlertType $t): string => $t->value)
            ->all();

        $this->assertContains('missing', $openTypes);
        $this->assertContains('outdated', $openTypes);
        $this->assertContains('conflict', $openTypes);

        // Fix all three issues
        $policy = KnowledgeSource::factory()->create([
            'business_id' => $business->id,
            'type' => KnowledgeSourceType::Policy,
            'title' => 'Clinic Hours',
            'last_verified_at' => now(),
        ]);
        KnowledgeVersion::factory()->create([
            'knowledge_source_id' => $policy->id,
            'is_approved' => true,
        ]);
        $agent->knowledgeSources()->attach($policy->id);

        $staleService->update(['last_verified_at' => now()]);
        $duplicateService->update(['title' => 'Dental Consultation Fees']);

        $audit->auditBusiness($business);

        $this->assertSame(0, $business->knowledgeAlerts()->whereNull('resolved_at')->count());
    }

    public function test_owner_can_bulk_import_faqs_via_json_paste_and_csv_file_upload(): void
    {
        $owner = User::factory()->create();
        $operator = User::factory()->create();
        $business = Business::factory()->create();
        $business->users()->attach($owner->id, ['role' => BusinessRole::Owner->value]);
        $business->users()->attach($operator->id, ['role' => BusinessRole::Operator->value]);

        // Operator cannot bulk import
        $this->actingAs($operator);
        Livewire::test(KnowledgeManager::class)
            ->set('entryMode', 'import')
            ->set('importJson', '[{"question": "Hours?", "answer": "9 AM to 6 PM"}]')
            ->call('importBulk')
            ->assertForbidden();

        // Owner loads sample JSON and imports
        $this->actingAs($owner);
        Livewire::test(KnowledgeManager::class)
            ->call('loadSampleImport')
            ->assertSet('entryMode', 'import')
            ->call('importBulk')
            ->assertHasNoErrors()
            ->assertSee('Imported 3 knowledge entries.');

        $this->assertSame(3, $business->knowledgeSources()->count());
        $this->assertDatabaseHas('knowledge_sources', [
            'business_id' => $business->id,
            'title' => 'What are your clinic hours?',
            'type' => KnowledgeSourceType::Faq->value,
        ]);
        $this->assertDatabaseHas('knowledge_sources', [
            'business_id' => $business->id,
            'title' => 'General Consultation Fee',
            'type' => KnowledgeSourceType::Service->value,
        ]);

        // Invalid JSON surfaces clean validation error
        Livewire::test(KnowledgeManager::class)
            ->set('entryMode', 'import')
            ->set('importJson', '{not valid json')
            ->call('importBulk')
            ->assertHasErrors(['importJson']);

        // Owner uploads CSV file saved as draft (not approved immediately)
        $csvContent = "question,answer,type\n\"Do you offer teleconsultation?\",\"Yes, video slots run 4 PM to 6 PM daily.\",faq\n\"Emergency Contact\",\"Call front desk directly for urgent symptoms.\",policy\n";
        $csvFile = UploadedFile::fake()->createWithContent('clinic-faqs.csv', $csvContent);

        Livewire::test(KnowledgeManager::class)
            ->set('entryMode', 'import')
            ->set('importApproveImmediately', false)
            ->set('importFile', $csvFile)
            ->call('importBulk')
            ->assertHasNoErrors()
            ->assertSee('Imported 2 knowledge entries.');

        $teleSource = KnowledgeSource::query()
            ->where('business_id', $business->id)
            ->where('title', 'Do you offer teleconsultation?')
            ->firstOrFail();

        $this->assertNull($teleSource->approvedVersion);
        $this->assertNotNull($teleSource->latestVersion);
    }
}
