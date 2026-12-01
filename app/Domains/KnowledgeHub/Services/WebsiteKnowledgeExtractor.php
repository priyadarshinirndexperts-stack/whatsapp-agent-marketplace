<?php

namespace App\Domains\KnowledgeHub\Services;

use App\Domains\AgentRuntime\Services\Llm\LlmDriverInterface;
use App\Domains\AgentRuntime\Services\Llm\LlmManager;
use App\Domains\AgentRuntime\Services\Llm\MockClinicLlmDriver;
use App\Domains\KnowledgeHub\Enums\KnowledgeSourceType;
use App\Models\Business;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Sleep;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Throwable;

class WebsiteKnowledgeExtractor
{
    public const MAX_ENTRIES = 40;

    private const MAX_ENTRIES_PER_PAGE = 8;

    private const MAX_CONTENT_LENGTH = 4000;

    private const MIN_CONTENT_LENGTH = 10;

    private const MAX_ATTEMPTS = 3;

    private const DEFAULT_WAIT_SECONDS = 20;

    /** Total time one import may spend waiting for rate limits, kept within the job timeout. */
    private const MAX_TOTAL_WAIT_SECONDS = 300;

    private const REPEAT_OVERLAP = 0.8;

    public function __construct(private LlmManager $llm) {}

    /**
     * Turn crawled pages into typed knowledge entries using the configured AI model.
     *
     * Pages the model cannot process are reported back, never saved as raw page text.
     *
     * @param  array<int, array{url: string, title: string, text: string}>  $pages
     * @return array{entries: array<int, array{type: KnowledgeSourceType, title: string, content: string, source_url: string}>, failed_urls: array<int, string>}
     *
     * @throws InvalidArgumentException When no AI model is configured.
     */
    public function extract(Business $business, array $pages): array
    {
        $driver = $this->llm->driver();

        if ($driver instanceof MockClinicLlmDriver) {
            throw new InvalidArgumentException('Reading websites needs an AI model, which is not set up yet. Please add your details manually or contact support.');
        }

        $entries = [];
        $failedUrls = [];
        $waitBudget = self::MAX_TOTAL_WAIT_SECONDS;

        foreach ($pages as $page) {
            $pageEntries = $this->extractPage($driver, $business, $page, $entries, $waitBudget);

            if ($pageEntries === null) {
                $failedUrls[] = $page['url'];

                continue;
            }

            foreach ($pageEntries as $entry) {
                $entries = $this->mergeEntry($entries, $entry);
            }
        }

        return [
            'entries' => array_slice($entries, 0, self::MAX_ENTRIES),
            'failed_urls' => $failedUrls,
        ];
    }

    /**
     * Whether two pieces of business-wide text state the same facts, so only one needs to be kept.
     */
    public function repeats(KnowledgeSourceType $type, string $content, string $otherContent): bool
    {
        [$words, $otherWords] = [$this->words($content), $this->words($otherContent)];

        if ($words === $otherWords) {
            return true;
        }

        // Products, listings and FAQs often differ by one word or price, so only identical text counts for them.
        if (! in_array($type, [KnowledgeSourceType::Policy, KnowledgeSourceType::Website], true)) {
            return false;
        }

        [$small, $large] = count($words) <= count($otherWords) ? [$words, $otherWords] : [$otherWords, $words];

        if ($small === []) {
            return false;
        }

        $newNumbers = array_filter(array_diff($small, $large), fn (string $word): bool => preg_match('/\d/', $word) === 1);

        return $newNumbers === [] && count(array_intersect($small, $large)) / count($small) >= self::REPEAT_OVERLAP;
    }

    /**
     * Ask the model about one page, waiting out rate limits. Returns null when it could not be processed.
     *
     * @param  array{url: string, title: string, text: string}  $page
     * @param  array<int, array{type: KnowledgeSourceType, title: string, content: string, source_url: string}>  $captured
     * @return array<int, array{type: KnowledgeSourceType, title: string, content: string, source_url: string}>|null
     */
    private function extractPage(LlmDriverInterface $driver, Business $business, array $page, array $captured, int &$waitBudget): ?array
    {
        for ($attempt = 1; $attempt <= self::MAX_ATTEMPTS; $attempt++) {
            try {
                $decoded = $driver->completeJson($this->systemPrompt($business), $this->pagePrompt($page, $captured));
                $entries = $this->normalizeAiEntries($decoded, $page['url']);

                if ($entries !== null) {
                    return $entries;
                }

                $error = 'The model reply was not in the expected format.';
                $wait = 0;
            } catch (RequestException $exception) {
                $error = $exception->getMessage();
                $status = $exception->response->status();

                // 429 is a rate limit; Groq answers 400 when the model produced invalid JSON, which a retry can fix.
                if ($status !== 429 && $status !== 400 && $status < 500) {
                    break;
                }

                $wait = $status === 429
                    ? max(1, (int) ceil((float) ($exception->response->header('Retry-After') ?: self::DEFAULT_WAIT_SECONDS)))
                    : 1;
            } catch (Throwable $exception) {
                $error = $exception->getMessage();
                $wait = 1;
            }

            if ($attempt === self::MAX_ATTEMPTS || $wait > $waitBudget) {
                break;
            }

            $waitBudget -= $wait;
            Sleep::for($wait)->seconds();
        }

        Log::warning('Website knowledge extraction failed for page', [
            'business_id' => $business->getKey(),
            'url' => $page['url'],
            'error' => $error ?? 'Unknown error',
        ]);

        return null;
    }

    /**
     * Add an entry unless it repeats one already captured; the fuller of two repeats is kept.
     *
     * @param  array<int, array{type: KnowledgeSourceType, title: string, content: string, source_url: string}>  $entries
     * @param  array{type: KnowledgeSourceType, title: string, content: string, source_url: string}  $entry
     * @return array<int, array{type: KnowledgeSourceType, title: string, content: string, source_url: string}>
     */
    private function mergeEntry(array $entries, array $entry): array
    {
        foreach ($entries as $index => $existing) {
            $sameTitle = Str::lower($existing['title']) === Str::lower($entry['title']);
            $sameFacts = $existing['type'] === $entry['type'] && $this->repeats($entry['type'], $existing['content'], $entry['content']);

            if (! $sameTitle && ! $sameFacts) {
                continue;
            }

            if (mb_strlen($entry['content']) > mb_strlen($existing['content'])) {
                $entries[$index] = $entry;
            }

            return $entries;
        }

        $entries[] = $entry;

        return $entries;
    }

    /**
     * @return array<int, string>
     */
    private function words(string $text): array
    {
        $words = array_values(array_unique(preg_split('/[^\p{L}\p{N}]+/u', Str::lower($text), -1, PREG_SPLIT_NO_EMPTY) ?: []));
        sort($words);

        return $words;
    }

    /**
     * Instructions that keep the model to facts actually stated on the page.
     */
    private function systemPrompt(Business $business): string
    {
        $industry = trim((string) $business->industry) !== '' ? (string) $business->industry : 'local business';
        $types = implode(', ', array_map(fn (KnowledgeSourceType $type): string => $type->value, KnowledgeSourceType::cases()));

        return <<<PROMPT
        You build the knowledge base for a WhatsApp customer-service assistant of a {$industry} business called "{$business->name}".
        You receive the text of one page from the business website. Extract the facts a customer might ask about:
        services and their prices, opening hours, location and contact details, staff or specialists, policies
        (cancellation, refunds, shipping, insurance, payment), and frequently asked questions.

        Rules:
        - Use only facts written on the page. Never invent prices, times, names or policies.
        - Ignore cookie notices, navigation menus, newsletter prompts and other boilerplate.
        - Write each entry as short, plain sentences the assistant can quote directly to a customer.
        - Group related facts into one entry (for example, all opening hours together) instead of one entry per line.
        - Return at most 8 entries. Return an empty list if the page has no useful facts.
        - "type" must be one of: {$types}. Use "faq" for question-and-answer pairs, "service" for services, products
          and prices, "policy" for hours, contact details and rules, "website" for general information about the business,
          and "listing" for one specific property for sale or rent (one entry per property: name or project, locality,
          type and bedrooms, size, price, and status such as ready to move or under construction).

        Respond with JSON only, in this shape:
        {"entries": [{"type": "service", "title": "Short descriptive title", "content": "The facts."}]}
        PROMPT;
    }

    /**
     * @param  array{url: string, title: string, text: string}  $page
     * @param  array<int, array{title: string}>  $captured
     */
    private function pagePrompt(array $page, array $captured): string
    {
        $known = $captured === []
            ? ''
            : 'Already captured from other pages (do not repeat these facts): '.implode('; ', array_column($captured, 'title'))."\n\n";

        return "{$known}Page URL: {$page['url']}\nPage title: {$page['title']}\n\nPage text:\n{$page['text']}";
    }

    /**
     * Validate and clean the model's JSON so only well-formed entries are stored.
     *
     * @param  array<string, mixed>  $decoded
     *                                         Returns null when the response is not in the expected shape, so the caller can fall back.
     * @return array<int, array{type: KnowledgeSourceType, title: string, content: string, source_url: string}>|null
     */
    private function normalizeAiEntries(array $decoded, string $sourceUrl): ?array
    {
        $rawEntries = $decoded['entries'] ?? null;

        if (! is_array($rawEntries) || ! array_is_list($rawEntries)) {
            return null;
        }

        $entries = [];

        foreach (array_slice($rawEntries, 0, self::MAX_ENTRIES_PER_PAGE) as $rawEntry) {
            if (! is_array($rawEntry)) {
                continue;
            }

            $title = trim(strip_tags((string) ($rawEntry['title'] ?? '')));
            $content = trim(strip_tags((string) ($rawEntry['content'] ?? '')));

            if ($title === '' || mb_strlen($content) < self::MIN_CONTENT_LENGTH) {
                continue;
            }

            $entries[] = [
                'type' => KnowledgeSourceType::tryFrom(Str::lower(trim((string) ($rawEntry['type'] ?? '')))) ?? KnowledgeSourceType::Website,
                'title' => Str::limit($title, 255, ''),
                'content' => Str::limit($content, self::MAX_CONTENT_LENGTH, ''),
                'source_url' => $sourceUrl,
            ];
        }

        return $entries;
    }
}
