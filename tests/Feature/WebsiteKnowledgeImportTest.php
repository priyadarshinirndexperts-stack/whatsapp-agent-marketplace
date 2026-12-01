<?php

namespace Tests\Feature;

use App\Domains\KnowledgeHub\Enums\KnowledgeSourceType;
use App\Domains\KnowledgeHub\Enums\WebsiteImportStatus;
use App\Domains\KnowledgeHub\Models\KnowledgeSource;
use App\Domains\KnowledgeHub\Models\KnowledgeVersion;
use App\Domains\KnowledgeHub\Models\WebsiteKnowledgeImport;
use App\Domains\KnowledgeHub\Services\KnowledgeAuditService;
use App\Domains\KnowledgeHub\Services\WebsiteCrawler;
use App\Domains\KnowledgeHub\Services\WebsiteKnowledgeExtractor;
use App\Domains\Marketplace\Models\AgentTemplate;
use App\Domains\Marketplace\Models\InstalledAgent;
use App\Enums\BusinessRole;
use App\Livewire\Marketplace\OnboardingWizard;
use App\Models\Business;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Livewire\Livewire;
use Tests\TestCase;

class WebsiteKnowledgeImportTest extends TestCase
{
    use RefreshDatabase;

    private Business $business;

    private InstalledAgent $agent;

    protected function setUp(): void
    {
        parent::setUp();

        $owner = User::factory()->create();
        $this->business = Business::factory()->create(['name' => 'Sunrise Dental', 'industry' => 'Healthcare & Clinics']);
        $this->business->users()->attach($owner->id, ['role' => BusinessRole::Owner->value]);

        $template = AgentTemplate::factory()->create(['required_knowledge' => ['service', 'policy']]);
        $this->agent = InstalledAgent::factory()->create([
            'business_id' => $this->business->id,
            'agent_template_id' => $template->id,
        ]);

        $this->actingAs($owner);
    }

    public function test_reading_a_website_creates_ai_drafted_entries_that_unlock_activation_once_approved(): void
    {
        config([
            'ai.driver' => 'openai',
            'ai.openai.api_key' => 'test-key',
            'ai.openai.base_url' => 'https://llm.example/v1',
        ]);

        Http::fake([
            'https://sunrise-dental.example/services' => Http::response($this->page('Our Services', 'Teeth cleaning costs 1500 rupees. Root canal treatment costs 6000 rupees.'), 200, ['Content-Type' => 'text/html']),
            'https://sunrise-dental.example/contact' => Http::response($this->page('Contact', 'We are open Monday to Saturday from 9 AM to 7 PM at MG Road, Pune.'), 200, ['Content-Type' => 'text/html']),
            'https://sunrise-dental.example/*' => Http::response('', 404),
            'https://sunrise-dental.example' => Http::response(
                $this->page('Sunrise Dental', 'Family dentistry in Pune for over twenty years with gentle, modern care.', [
                    '/services' => 'Services',
                    '/contact' => 'Contact us',
                    '/images/team.jpg' => 'Photo',
                    'mailto:hello@sunrise-dental.example' => 'Email',
                    'https://other-site.example/offer' => 'Partner',
                ]),
                200,
                ['Content-Type' => 'text/html']
            ),
            'https://llm.example/v1/chat/completions' => Http::sequence()
                ->push($this->llmReply([['type' => 'website', 'title' => 'About Sunrise Dental', 'content' => 'Family dentistry in Pune for over twenty years.']]))
                ->push($this->llmReply([['type' => 'service', 'title' => 'Treatment prices', 'content' => 'Teeth cleaning costs 1500 rupees. Root canal costs 6000 rupees.']]))
                ->push($this->llmReply([['type' => 'policy', 'title' => 'Opening hours and location', 'content' => 'Open Monday to Saturday, 9 AM to 7 PM, at MG Road, Pune.']])),
        ]);

        $component = Livewire::test(OnboardingWizard::class, ['installedAgent' => $this->agent])
            ->call('goToStep', 2)
            ->set('websiteUrl', 'sunrise-dental.example')
            ->call('startWebsiteImport')
            ->assertSee('3 entries to review')
            ->assertSee('Treatment prices')
            ->assertSee('Opening hours and location');

        $import = WebsiteKnowledgeImport::query()->sole();
        $this->assertSame(WebsiteImportStatus::Completed, $import->status);
        $this->assertSame('https://sunrise-dental.example', $import->url);
        $this->assertSame(3, $import->pages_crawled);
        $this->assertSame(3, $import->entries_created);

        Http::assertNotSent(fn (Request $request): bool => str_contains($request->url(), 'other-site.example') || str_ends_with($request->url(), '.jpg'));

        $drafts = KnowledgeVersion::query()->with('source')->get();
        $this->assertCount(3, $drafts);
        $this->assertTrue($drafts->every(fn (KnowledgeVersion $version): bool => $version->is_approved === false));
        $this->assertSame('ai', $drafts->first()->metadata['extracted_by']);
        $this->assertSame(
            [KnowledgeSourceType::Policy, KnowledgeSourceType::Service, KnowledgeSourceType::Website],
            $drafts->map(fn (KnowledgeVersion $version): KnowledgeSourceType => $version->source->type)->sortBy('value')->values()->all()
        );

        $audit = app(KnowledgeAuditService::class);
        $this->assertCount(3, $this->agent->knowledgeSources()->get());
        $this->assertSame(['service', 'policy'], $audit->missingRequiredTypesForAgent($this->agent->fresh()));

        $component->call('approveAllDrafts')
            ->assertSee('3 entries approved')
            ->assertDontSee('entries to review');

        $this->assertSame(0, KnowledgeVersion::query()->where('is_approved', false)->count());
        $this->assertSame([], $audit->missingRequiredTypesForAgent($this->agent->fresh()));
    }

    public function test_nothing_is_saved_when_no_ai_model_is_configured(): void
    {
        config(['ai.driver' => 'mock']);

        Http::fake([
            'https://sunrise-dental.example/*' => Http::response('', 404),
            'https://sunrise-dental.example' => Http::response(
                $this->page('Sunrise Dental Pricing', 'Teeth cleaning costs 1500 rupees and a consultation costs 500 rupees.'),
                200,
                ['Content-Type' => 'text/html']
            ),
        ]);

        Livewire::test(OnboardingWizard::class, ['installedAgent' => $this->agent])
            ->call('goToStep', 2)
            ->set('websiteUrl', 'https://sunrise-dental.example')
            ->call('startWebsiteImport')
            ->assertSee('needs an AI model');

        $this->assertSame(0, KnowledgeSource::query()->count());
    }

    public function test_rate_limited_pages_are_retried_after_waiting(): void
    {
        $this->useFakeAi();
        Sleep::fake();

        Http::fake([
            'https://sunrise-dental.example/*' => Http::response('', 404),
            'https://sunrise-dental.example' => Http::response($this->page('Prices', 'Teeth cleaning costs 1500 rupees at our clinic.'), 200, ['Content-Type' => 'text/html']),
            'https://llm.example/v1/chat/completions' => Http::sequence()
                ->push('slow down', 429, ['Retry-After' => '7'])
                ->push($this->llmReply([['type' => 'service', 'title' => 'Cleaning', 'content' => 'Teeth cleaning costs 1500 rupees.']])),
        ]);

        Livewire::test(OnboardingWizard::class, ['installedAgent' => $this->agent])
            ->set('websiteUrl', 'https://sunrise-dental.example')
            ->call('startWebsiteImport');

        $this->assertSame('Cleaning', KnowledgeSource::query()->sole()->title);
        $this->assertNull(WebsiteKnowledgeImport::query()->sole()->failed_pages);
        Sleep::assertSlept(fn ($duration): bool => (int) $duration->totalSeconds === 7);
    }

    public function test_unread_pages_are_listed_not_saved_and_can_be_retried(): void
    {
        $this->useFakeAi();
        Sleep::fake();
        $busy = true;

        Http::fake(function (Request $request) use (&$busy) {
            if (str_contains($request->url(), 'llm.example')) {
                $isServicesPage = str_contains($request['messages'][1]['content'], 'Page URL: https://sunrise-dental.example/services');

                if ($isServicesPage && $busy) {
                    return Http::response('slow down', 429, ['Retry-After' => '1']);
                }

                return Http::response($this->llmReply([$isServicesPage
                    ? ['type' => 'service', 'title' => 'Root canal', 'content' => 'Root canal treatment costs 6000 rupees.']
                    : ['type' => 'website', 'title' => 'About us', 'content' => 'Family dentistry in Pune.']]));
            }

            return match (rtrim($request->url(), '/')) {
                'https://sunrise-dental.example' => Http::response($this->page('Home', 'Family dentistry in Pune for over twenty years.', ['/services' => 'Services']), 200, ['Content-Type' => 'text/html']),
                'https://sunrise-dental.example/services' => Http::response($this->page('Services', 'Root canal treatment costs 6000 rupees here.'), 200, ['Content-Type' => 'text/html']),
                default => Http::response('', 404),
            };
        });

        $component = Livewire::test(OnboardingWizard::class, ['installedAgent' => $this->agent])
            ->call('goToStep', 2)
            ->set('websiteUrl', 'https://sunrise-dental.example')
            ->call('startWebsiteImport')
            ->assertSee("We couldn't read 1 page", false)
            ->assertSee('1 entry to review');

        $this->assertSame(['About us'], KnowledgeSource::query()->pluck('title')->all());

        $busy = false;

        $component->call('retryFailedPages')
            ->assertSee('2 entries to review')
            ->assertDontSee('Try these pages again');

        $this->assertSame(['About us', 'Root canal'], KnowledgeSource::query()->orderBy('id')->pluck('title')->all());
    }

    public function test_repeated_business_facts_are_merged_but_similar_products_are_kept(): void
    {
        $extractor = app(WebsiteKnowledgeExtractor::class);

        $this->assertTrue($extractor->repeats(
            KnowledgeSourceType::Policy,
            'Showroom at 33 Changi South Ave. Open Monday to Friday 09:00 to 18:00, closed weekends.',
            'Open Monday to Friday 09:00 to 18:00. Showroom at 33 Changi South Ave, closed weekends.',
        ));
        $this->assertFalse($extractor->repeats(
            KnowledgeSourceType::Policy,
            'Open Monday to Friday 09:00 to 18:00.',
            'Open Monday to Friday 09:00 to 17:00.',
        ));
        $this->assertFalse($extractor->repeats(
            KnowledgeSourceType::Service,
            'T04 chair with adjustable armrest and lumbar support, price 225.',
            'T04 chair with adjustable armrest and lumbar support, price 243.',
        ));
    }

    public function test_popups_menus_and_forms_are_removed_before_the_ai_reads_a_page(): void
    {
        $html = '<html><body><div class="login-popup">Username Password Remember Me</div>'
            .'<nav>Shop By Brands</nav><div id="mega-menu">Sofas Chairs</div>'
            .'<form><button>Add to cart</button></form>'
            .'<main><h1>T04 Chair</h1><p>Adjustable lumbar support with a two year warranty, delivered free anywhere in the city.</p></main>'
            .'<section class="related products">Other chairs you may like</section>'
            .'<footer>Open Monday to Friday</footer></body></html>';

        $text = app(WebsiteCrawler::class)->htmlToText($html);

        $this->assertStringContainsString('two year warranty', $text);
        $this->assertStringContainsString('Open Monday to Friday', $text);

        foreach (['Username', 'Shop By Brands', 'Sofas', 'Add to cart', 'Other chairs'] as $clutter) {
            $this->assertStringNotContainsString($clutter, $text);
        }
    }

    public function test_a_page_wrapped_entirely_in_a_form_keeps_its_text(): void
    {
        $text = app(WebsiteCrawler::class)->htmlToText('<html><body><form id="aspnetForm"><p>Our clinic is open every weekday from nine to six.</p></form></body></html>');

        $this->assertStringContainsString('open every weekday', $text);
    }

    public function test_pages_where_the_ai_finds_no_business_facts_are_skipped(): void
    {
        config([
            'ai.driver' => 'openai',
            'ai.openai.api_key' => 'test-key',
            'ai.openai.base_url' => 'https://llm.example/v1',
        ]);

        Http::fake([
            'https://sunrise-dental.example/*' => Http::response('', 404),
            'https://sunrise-dental.example' => Http::response(
                $this->page('Our Blog', 'Ten tips for a brighter smile and other stories from our team this season.'),
                200,
                ['Content-Type' => 'text/html']
            ),
            'https://llm.example/v1/chat/completions' => Http::response($this->llmReply([])),
        ]);

        Livewire::test(OnboardingWizard::class, ['installedAgent' => $this->agent])
            ->call('goToStep', 2)
            ->set('websiteUrl', 'https://sunrise-dental.example')
            ->call('startWebsiteImport')
            ->assertSee('found no services, prices, hours or FAQs');

        $this->assertSame(0, WebsiteKnowledgeImport::query()->sole()->entries_created);
        $this->assertSame(0, KnowledgeVersion::query()->count());
    }

    public function test_private_network_addresses_are_refused_before_any_request(): void
    {
        Http::fake();

        Livewire::test(OnboardingWizard::class, ['installedAgent' => $this->agent])
            ->set('websiteUrl', 'http://127.0.0.1/admin')
            ->call('startWebsiteImport')
            ->assertSee('Please enter your public website address');

        $this->assertSame(0, WebsiteKnowledgeImport::query()->count());
        Http::assertNothingSent();
    }

    public function test_redirects_to_private_networks_are_not_followed(): void
    {
        Http::fake([
            'https://sunrise-dental.example' => Http::response('', 302, ['Location' => 'http://169.254.169.254/latest/meta-data']),
        ]);

        Livewire::test(OnboardingWizard::class, ['installedAgent' => $this->agent])
            ->set('websiteUrl', 'https://sunrise-dental.example')
            ->call('startWebsiteImport');

        $import = WebsiteKnowledgeImport::query()->sole();
        $this->assertSame(WebsiteImportStatus::Failed, $import->status);
        $this->assertNotNull($import->error_message);

        Http::assertSentCount(1);
        Http::assertNotSent(fn (Request $request): bool => str_contains($request->url(), '169.254.169.254'));
    }

    public function test_a_draft_can_be_edited_and_approved_or_discarded(): void
    {
        $import = WebsiteKnowledgeImport::factory()->completed()->create([
            'business_id' => $this->business->id,
            'installed_agent_id' => $this->agent->id,
            'pages_crawled' => 2,
            'entries_created' => 2,
        ]);
        $keep = $this->draftFor($import, 'Prices', 'Cleaning is 1500 rupees.');
        $discard = $this->draftFor($import, 'Cookie notice', 'We use cookies on this site.');

        Livewire::test(OnboardingWizard::class, ['installedAgent' => $this->agent])
            ->call('goToStep', 2)
            ->call('startEditingDraft', $keep->id)
            ->set('draftTitle', 'Cleaning price')
            ->set('draftType', 'service')
            ->set('draftContent', 'Teeth cleaning costs 1500 rupees.')
            ->call('saveDraft')
            ->assertHasNoErrors()
            ->call('discardDraft', $discard->id)
            ->assertSee('All entries from');

        $keep->refresh();
        $this->assertTrue($keep->is_approved);
        $this->assertSame('Teeth cleaning costs 1500 rupees.', $keep->content);
        $this->assertSame('Cleaning price', $keep->source->title);
        $this->assertSame(KnowledgeSourceType::Service, $keep->source->type);
        $this->assertTrue($this->agent->knowledgeSources()->whereKey($keep->knowledge_source_id)->exists());
        $this->assertNull(KnowledgeSource::query()->find($discard->knowledge_source_id));
    }

    public function test_drafts_from_another_workspace_cannot_be_approved(): void
    {
        $otherBusiness = Business::factory()->create();
        $otherImport = WebsiteKnowledgeImport::factory()->completed()->create(['business_id' => $otherBusiness->id]);
        $foreignDraft = $this->draftFor($otherImport, 'Their prices', 'Not your content at all.');

        Livewire::test(OnboardingWizard::class, ['installedAgent' => $this->agent])
            ->call('approveDraft', $foreignDraft->id)
            ->assertNotFound();

        $this->assertFalse($foreignDraft->fresh()->is_approved);
    }

    private function useFakeAi(): void
    {
        config([
            'ai.driver' => 'openai',
            'ai.openai.api_key' => 'test-key',
            'ai.openai.base_url' => 'https://llm.example/v1',
        ]);
    }

    /**
     * @param  array<string, string>  $links
     */
    private function page(string $title, string $body, array $links = []): string
    {
        $anchors = collect($links)->map(fn (string $text, string $href): string => "<a href=\"{$href}\">{$text}</a>")->implode(' ');

        return "<html><head><title>{$title}</title><script>var tracking = 1;</script></head>"
            ."<body><nav>{$anchors}</nav><h1>{$title}</h1><p>{$body}</p><p>Call us any time to learn more about our clinic and our friendly team.</p></body></html>";
    }

    /**
     * @param  array<int, array{type: string, title: string, content: string}>  $entries
     * @return array<string, mixed>
     */
    private function llmReply(array $entries): array
    {
        return ['choices' => [['message' => ['content' => json_encode(['entries' => $entries])]]]];
    }

    private function draftFor(WebsiteKnowledgeImport $import, string $title, string $content): KnowledgeVersion
    {
        $source = KnowledgeSource::factory()->create([
            'business_id' => $import->business_id,
            'title' => $title,
            'last_verified_at' => null,
        ]);

        return KnowledgeVersion::factory()->create([
            'knowledge_source_id' => $source->id,
            'version' => 1,
            'content' => $content,
            'is_approved' => false,
            'metadata' => ['import_format' => 'website_crawl', 'website_import_id' => $import->id],
        ]);
    }
}
