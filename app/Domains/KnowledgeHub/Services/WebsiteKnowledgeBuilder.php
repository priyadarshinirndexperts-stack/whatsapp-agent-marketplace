<?php

namespace App\Domains\KnowledgeHub\Services;

use App\Domains\KnowledgeHub\Enums\KnowledgeSourceType;
use App\Domains\KnowledgeHub\Enums\WebsiteImportStatus;
use App\Domains\KnowledgeHub\Models\KnowledgeSource;
use App\Domains\KnowledgeHub\Models\KnowledgeVersion;
use App\Domains\KnowledgeHub\Models\WebsiteKnowledgeImport;
use App\Domains\Marketplace\Models\InstalledAgent;
use App\Models\Business;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class WebsiteKnowledgeBuilder
{
    public const IMPORT_FORMAT = 'website_crawl';

    public function __construct(
        private WebsiteCrawler $crawler,
        private WebsiteKnowledgeExtractor $extractor,
        private KnowledgeAuditService $audit,
    ) {}

    /**
     * Crawl the import's website, extract entries, and store them as drafts awaiting the client's approval.
     */
    public function run(WebsiteKnowledgeImport $import): void
    {
        $business = $import->business;

        $import->update(['status' => WebsiteImportStatus::Crawling, 'error_message' => null]);
        $pages = $import->retry_urls
            ? $this->crawler->fetchPages($import->retry_urls)
            : $this->crawler->crawl($import->url);

        $import->update(['status' => WebsiteImportStatus::Extracting, 'pages_crawled' => count($pages)]);
        ['entries' => $entries, 'failed_urls' => $failedUrls] = $this->extractor->extract($business, $pages);

        if (count($failedUrls) === count($pages)) {
            $import->update(['failed_pages' => $failedUrls]);

            throw new InvalidArgumentException('Our AI could not read your pages just now, usually because it is busy. Nothing was saved. Please try again in a few minutes.');
        }

        $agent = $import->installedAgent;
        $privateTo = $agent instanceof InstalledAgent && $agent->isCustom() ? $agent : null;
        $entries = $this->withoutAlreadySaved($import->business_id, $entries, $privateTo);

        $sourceIds = DB::transaction(function () use ($import, $entries, $privateTo): array {
            $ids = [];

            foreach ($entries as $entry) {
                $source = KnowledgeSource::query()->create([
                    'business_id' => $import->business_id,
                    'type' => $entry['type'],
                    'title' => $entry['title'],
                    'is_shared' => $privateTo === null,
                    'last_verified_at' => null,
                ]);

                KnowledgeVersion::query()->create([
                    'knowledge_source_id' => $source->getKey(),
                    'version' => 1,
                    'content' => $entry['content'],
                    'metadata' => [
                        'imported' => true,
                        'import_format' => self::IMPORT_FORMAT,
                        'website_import_id' => $import->getKey(),
                        'source_url' => $entry['source_url'],
                        'extracted_by' => 'ai',
                    ],
                    'is_approved' => false,
                ]);

                $ids[] = $source->getKey();
            }

            return $ids;
        });

        // Imports started from the Knowledge Hub are shared, so every agent in the workspace gets them.
        $agents = $agent instanceof InstalledAgent ? [$agent] : $business->installedAgents()->whereNotNull('agent_template_id')->get();

        foreach ($sourceIds === [] ? [] : $agents as $linkedAgent) {
            $linkedAgent->knowledgeSources()->syncWithoutDetaching($sourceIds);
        }

        $import->update([
            'status' => WebsiteImportStatus::Completed,
            'entries_created' => count($sourceIds),
            'failed_pages' => $failedUrls ?: null,
            'completed_at' => now(),
        ]);

        $this->audit->auditBusiness($business);
    }

    /**
     * Drop entries the workspace already has, so reading a website again does not create duplicates.
     *
     * @param  array<int, array{type: KnowledgeSourceType, title: string, content: string, source_url: string}>  $entries
     * @return array<int, array{type: KnowledgeSourceType, title: string, content: string, source_url: string}>
     */
    private function withoutAlreadySaved(int $businessId, array $entries, ?InstalledAgent $privateTo): array
    {
        $saved = KnowledgeSource::query()
            ->with('latestVersion')
            ->where('business_id', $businessId)
            ->when($privateTo, fn ($query, InstalledAgent $agent) => $query->whereHas(
                'installedAgents',
                fn ($linked) => $linked->where('installed_agents.id', $agent->getKey()),
            ))
            ->get();

        return array_values(array_filter($entries, fn (array $entry): bool => ! $saved->contains(
            fn (KnowledgeSource $source): bool => $source->type === $entry['type']
                && $source->latestVersion !== null
                && $this->extractor->repeats($entry['type'], $source->latestVersion->content, $entry['content'])
        )));
    }

    /**
     * Imported entries for this agent that the client has not yet approved or discarded.
     *
     * @return Collection<int, KnowledgeVersion>
     */
    public function pendingDraftsForAgent(Business $business, InstalledAgent $agent): Collection
    {
        $importIds = WebsiteKnowledgeImport::query()
            ->where('business_id', $business->getKey())
            ->where('installed_agent_id', $agent->getKey())
            ->pluck('id')
            ->all();

        return KnowledgeVersion::query()
            ->with('source')
            ->whereHas('source', fn ($query) => $query->where('business_id', $business->getKey()))
            ->where('is_approved', false)
            ->where(fn ($query) => $query
                ->whereIn('metadata->website_import_id', $importIds)
                ->orWhere(fn ($upload) => $upload
                    ->where('metadata->imported', true)
                    ->whereHas('source.installedAgents', fn ($linked) => $linked->where('installed_agents.id', $agent->getKey()))))
            ->orderBy('id')
            ->get();
    }
}
