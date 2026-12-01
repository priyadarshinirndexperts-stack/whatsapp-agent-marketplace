<?php

namespace Tests\Feature;

use App\Domains\AgentRuntime\Services\AgentOrchestrator;
use App\Domains\KnowledgeHub\Models\KnowledgeChunk;
use App\Domains\KnowledgeHub\Models\KnowledgeSource;
use App\Domains\KnowledgeHub\Models\KnowledgeVersion;
use App\Domains\KnowledgeHub\Services\KnowledgeRetriever;
use App\Domains\KnowledgeHub\Services\TextChunker;
use App\Domains\Marketplace\Models\AgentTemplate;
use App\Domains\Marketplace\Models\InstalledAgent;
use App\Enums\BusinessRole;
use App\Livewire\KnowledgeHub\KnowledgeManager;
use App\Livewire\Marketplace\OnboardingWizard;
use App\Models\Business;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

class KnowledgeVectorSearchTest extends TestCase
{
    use RefreshDatabase;

    private Business $business;

    private InstalledAgent $agent;

    private bool $searchIsDown = false;

    protected function setUp(): void
    {
        parent::setUp();

        $this->business = Business::factory()->create(['name' => 'Skyline Realty', 'industry' => 'Real Estate']);
        $this->agent = InstalledAgent::factory()->create([
            'business_id' => $this->business->id,
            'agent_template_id' => AgentTemplate::factory()->create()->id,
        ]);

        $owner = User::factory()->create();
        $this->business->users()->attach($owner->id, ['role' => BusinessRole::Owner->value]);
        $this->actingAs($owner);
    }

    public function test_search_finds_entries_by_meaning_and_returns_nothing_for_unrelated_questions(): void
    {
        $this->useFakeEmbeddings();
        $this->knowledge('Lakeview Heights', '2 BHK apartment in Whitefield for 82 lakh.');
        $this->knowledge('Office hours', 'Our office is open Monday to Saturday.');

        $this->assertSame(2, KnowledgeChunk::query()->count());

        $this->assertSame(['Lakeview Heights'], $this->search('Any flat available?'));
        $this->assertSame(['Office hours'], $this->search('What are your timings?'));
        $this->assertSame([], $this->search('Who won the cricket match?'));
        $this->assertCount(2, $this->search(null));

        Http::assertSent(fn (Request $request): bool => $request->hasHeader('x-goog-api-key', 'embed-key')
            && $request['requests'][0]['content']['parts'][0]['text'] === 'task: search result | query: Any flat available?'
            && ! str_contains($request->url(), 'embed-key'));
    }

    public function test_only_approved_text_is_searched_and_edits_are_reindexed(): void
    {
        $this->useFakeEmbeddings();
        $source = $this->knowledge('Lakeview Heights', '2 BHK apartment in Whitefield for 82 lakh.');
        KnowledgeVersion::factory()->draft()->create([
            'knowledge_source_id' => $source->id,
            'version' => 2,
            'content' => '2 BHK apartment in Whitefield for 90 lakh.',
        ]);

        $result = app(KnowledgeRetriever::class)->approvedForAgent($this->agent, 'flat price');

        $this->assertStringContainsString('82 lakh', $result->sole()['content']);

        $version = $source->versions()->where('version', 1)->sole();
        $version->update(['content' => '2 BHK apartment in Whitefield for 85 lakh.']);

        $this->assertStringContainsString('85 lakh', $version->chunks()->sole()->content);
    }

    public function test_words_are_matched_when_search_is_unavailable_or_entries_are_not_indexed(): void
    {
        $this->knowledge('Lakeview Heights', '2 BHK apartment in Whitefield for 82 lakh.');
        $this->useFakeEmbeddings();

        // Created before the key was added, so it has no vectors yet.
        $this->assertSame(['Lakeview Heights'], $this->search('Who won the cricket match?'));

        $this->artisan('knowledge:index')->assertSuccessful();
        $this->assertSame([], $this->search('Who won the cricket match?'));

        $this->searchIsDown = true;
        $this->assertSame(['Lakeview Heights'], $this->search('Who won the cricket match?'));
    }

    public function test_no_embeddings_are_requested_without_a_key(): void
    {
        Http::fake();

        $this->knowledge('Lakeview Heights', '2 BHK apartment in Whitefield for 82 lakh.');

        $this->assertSame(['Lakeview Heights'], $this->search('flat'));
        $this->assertSame(0, KnowledgeChunk::query()->count());
        Http::assertNothingSent();
    }

    public function test_the_agent_is_told_to_answer_only_from_business_data(): void
    {
        config(['ai.driver' => 'openai', 'ai.openai.api_key' => 'test-key', 'ai.openai.base_url' => 'https://llm.example/v1']);
        Http::fake(['https://llm.example/v1/chat/completions' => Http::response(['choices' => [['message' => ['content' => json_encode([
            'reply_text' => 'I am not sure.', 'should_escalate' => true, 'escalation_reason' => 'Information not available',
        ])]]]])]);

        $turn = app(AgentOrchestrator::class)->handleTurn($this->agent, 'sess-1', 'Do you sell farmland?');

        $this->assertTrue($turn->escalated);
        Http::assertSent(fn (Request $request): bool => str_contains($request['messages'][0]['content'], 'Never answer from general knowledge')
            && str_contains($request['messages'][0]['content'], 'No approved business information matches this message'));
    }

    public function test_long_text_is_split_into_overlapping_pieces(): void
    {
        $sentences = collect(range(1, 60))->map(fn (int $number): string => "Sentence number {$number} describes one property detail.");

        $chunks = (new TextChunker)->split($sentences->implode(' '));

        $this->assertGreaterThan(1, count($chunks));
        $this->assertTrue(collect($chunks)->every(fn (string $chunk): bool => mb_strlen($chunk) <= 800));
        $this->assertTrue($sentences->every(fn (string $sentence): bool => collect($chunks)->contains(fn (string $chunk): bool => str_contains($chunk, $sentence))));
    }

    public function test_an_uploaded_text_file_becomes_a_draft_that_agents_use_once_approved(): void
    {
        $this->useFakeEmbeddings();

        $component = Livewire::test(KnowledgeManager::class)
            ->assertSee('Upload Data')
            ->assertSee('Website URL')
            ->set('importFile', UploadedFile::fake()->createWithContent('property-list.txt', "Green Meadows\n3 BHK apartment in Indiranagar for 1.45 crore."))
            ->call('importBulk')
            ->assertHasNoErrors()
            ->assertSee('waiting for your review');

        $source = KnowledgeSource::query()->sole();
        $this->assertSame('Property List', $source->title);
        $this->assertTrue($this->agent->knowledgeSources()->whereKey($source->id)->exists());
        $this->assertSame([], $this->search('flat'));

        $component->call('approveAllDrafts')->assertDontSee('waiting for your review');

        $this->assertSame(['Property List'], $this->search('flat'));
    }

    public function test_csv_uploads_still_create_one_entry_per_row(): void
    {
        Livewire::test(KnowledgeManager::class)
            ->set('importJson', "title,content\nParking,Free parking is available.\nVisits,Site visits run daily.")
            ->call('importBulk')
            ->assertHasNoErrors();

        $this->assertSame(['Parking', 'Visits'], KnowledgeSource::query()->orderBy('id')->pluck('title')->all());
    }

    public function test_the_setup_wizard_offers_upload_with_review(): void
    {
        Livewire::test(OnboardingWizard::class, ['installedAgent' => $this->agent])
            ->call('goToStep', 2)
            ->assertSee('Option 1: Upload your data')
            ->assertSee('Option 2: Build from your website')
            ->set('uploadText', 'Site visits run every day from 10 AM to 6 PM.')
            ->call('uploadKnowledge')
            ->assertHasNoErrors()
            ->assertSee('1 entry to review')
            ->call('approveAllDrafts');

        $this->assertTrue(KnowledgeVersion::query()->sole()->is_approved);
    }

    /**
     * A tiny stand-in model: each topic is one direction, so related words land close together.
     */
    private function useFakeEmbeddings(): void
    {
        config(['ai.embeddings.api_key' => 'embed-key', 'ai.embeddings.base_url' => 'https://embed.example/v1beta']);

        Http::fake(['https://embed.example/*' => function (Request $request) {
            if ($this->searchIsDown && str_contains($request['requests'][0]['content']['parts'][0]['text'], 'task: search result')) {
                return Http::response('down', 503);
            }

            return Http::response(['embeddings' => array_map(function (array $item): array {
                $text = strtolower($item['content']['parts'][0]['text']);

                return ['values' => [
                    preg_match('/flat|apartment|bhk/', $text) ? 1.0 : 0.0,
                    preg_match('/open|timings|hours/', $text) ? 1.0 : 0.0,
                    preg_match('/cricket/', $text) ? 1.0 : 0.0,
                ]];
            }, $request['requests'])]);
        }]);
    }

    private function knowledge(string $title, string $content): KnowledgeSource
    {
        $source = KnowledgeSource::factory()->create(['business_id' => $this->business->id, 'title' => $title]);
        KnowledgeVersion::factory()->create(['knowledge_source_id' => $source->id, 'version' => 1, 'content' => $content]);
        $this->agent->knowledgeSources()->attach($source->id);

        return $source;
    }

    /**
     * @return array<int, string>
     */
    private function search(?string $query): array
    {
        return app(KnowledgeRetriever::class)->approvedForAgent($this->agent, $query)->pluck('title')->all();
    }
}
