<?php

namespace App\Domains\KnowledgeHub\Services;

use App\Domains\Integrations\Services\WebsiteIntegrationService;
use App\Domains\KnowledgeHub\Enums\KnowledgeSourceType;
use App\Domains\KnowledgeHub\Models\KnowledgeSource;
use App\Domains\KnowledgeHub\Models\KnowledgeVersion;
use App\Models\Business;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use InvalidArgumentException;
use JsonException;

class KnowledgeImporter
{
    private const MAX_ITEMS_PER_IMPORT = 100;

    private const MAX_TEXT_PART_CHARS = 12000;

    public function __construct(private WebsiteIntegrationService $websiteIntegrations) {}

    /**
     * Import an uploaded file or pasted text: JSON and CSV become one entry per row, anything else is kept as text.
     *
     * @return array{imported: int, skipped: int, source_ids: array<int, int>}
     */
    public function importUpload(
        Business $business,
        ?User $actor,
        string $rawInput,
        ?string $fileName = null,
        KnowledgeSourceType $defaultType = KnowledgeSourceType::Faq,
        bool $approveImmediately = false,
    ): array {
        $trimmed = ltrim(trim($rawInput), "\xEF\xBB\xBF");
        $extension = Str::lower(pathinfo((string) $fileName, PATHINFO_EXTENSION));
        $firstLine = Str::lower(trim((string) strtok($trimmed, "\r\n")));
        $looksStructured = in_array($extension, ['json', 'csv'], true)
            || preg_match('/^[\[{]/', $trimmed) === 1
            || preg_match('/^"?(title|question|q|name|type|category)"?\s*,/', $firstLine) === 1;

        if ($trimmed === '' || $looksStructured) {
            return $this->import($business, $actor, $trimmed, in_array($extension, ['json', 'csv'], true) ? $extension : 'auto', $defaultType, $approveImmediately);
        }

        if (! mb_check_encoding($trimmed, 'UTF-8') || str_contains($trimmed, "\0")) {
            throw new InvalidArgumentException('That file is not plain text. Upload a CSV, JSON, or UTF-8 text file.');
        }

        $title = $fileName !== null
            ? Str::headline(pathinfo($fileName, PATHINFO_FILENAME))
            : Str::limit((string) strtok($trimmed, "\r\n"), 80, '');

        $parts = $this->splitText($trimmed);
        $entries = [];

        foreach ($parts as $index => $part) {
            $entries[] = [
                'title' => count($parts) > 1 ? "{$title} (part ".($index + 1).')' : $title,
                'content' => $part,
                'type' => $defaultType,
            ];
        }

        $sourceIds = $this->persistEntries($business, $actor, $entries, 'text', $approveImmediately, true);

        return ['imported' => count($entries), 'skipped' => 0, 'source_ids' => $sourceIds];
    }

    /**
     * Cut long text into parts at line breaks so each fits in one knowledge entry.
     *
     * @return array<int, string>
     */
    private function splitText(string $text): array
    {
        $parts = [];
        $current = '';

        foreach (preg_split('/\R/u', $text) ?: [] as $line) {
            foreach ($line === '' ? [''] : mb_str_split($line, self::MAX_TEXT_PART_CHARS) as $piece) {
                if ($current !== '' && mb_strlen($current) + mb_strlen($piece) + 1 > self::MAX_TEXT_PART_CHARS) {
                    $parts[] = trim($current);
                    $current = '';
                }

                $current .= $piece."\n";
            }
        }

        if (trim($current) !== '') {
            $parts[] = trim($current);
        }

        if (count($parts) > self::MAX_ITEMS_PER_IMPORT) {
            throw new InvalidArgumentException('That text is too long. Please split it into smaller files.');
        }

        return $parts;
    }

    /**
     * Parse and import bulk knowledge entries from JSON or CSV into the business Knowledge Hub.
     *
     * @return array{imported: int, skipped: int, source_ids: array<int, int>}
     */
    public function import(
        Business $business,
        ?User $actor,
        string $rawInput,
        string $format = 'auto',
        KnowledgeSourceType $defaultType = KnowledgeSourceType::Faq,
        bool $approveImmediately = true,
        bool $isShared = true,
    ): array {
        $trimmed = ltrim(trim($rawInput), "\xEF\xBB\xBF");

        if ($trimmed === '') {
            throw new InvalidArgumentException('Provide a JSON/CSV file or paste JSON entries to import.');
        }

        $detectedFormat = $this->resolveFormat($trimmed, $format);
        $rawItems = $detectedFormat === 'csv'
            ? $this->parseCsv($trimmed)
            : $this->parseJson($trimmed);

        if (count($rawItems) > self::MAX_ITEMS_PER_IMPORT) {
            throw new InvalidArgumentException('You can import up to '.self::MAX_ITEMS_PER_IMPORT.' entries per batch.');
        }

        $normalized = [];
        $skipped = 0;

        foreach ($rawItems as $item) {
            $parsed = $this->normalizeItem($item, $defaultType);

            if ($parsed === null) {
                $skipped++;

                continue;
            }

            $normalized[] = $parsed;
        }

        if ($normalized === []) {
            throw new InvalidArgumentException('No valid entries found. Each item needs a title/question and content/answer.');
        }

        $sourceIds = $this->persistEntries($business, $actor, $normalized, $detectedFormat, $approveImmediately, $isShared);

        return [
            'imported' => count($normalized),
            'skipped' => $skipped,
            'source_ids' => $sourceIds,
        ];
    }

    /**
     * Fetch a public webpage or WordPress/JSON endpoint safely and import cleaned knowledge entries.
     *
     * @return array{imported: int, skipped: int}
     */
    public function importFromUrl(
        Business $business,
        ?User $actor,
        string $url,
        KnowledgeSourceType $defaultType = KnowledgeSourceType::Website,
        bool $approveImmediately = false,
        bool $isShared = true,
    ): array {
        $cleanUrl = trim($url);
        $this->websiteIntegrations->validateWebhookUrl($cleanUrl);

        $request = Http::timeout(10)
            ->withoutRedirecting()
            ->accept('text/html,application/json');

        $caBundle = trim((string) config('whatsapp.ca_bundle'));
        if ($caBundle !== '' && is_file($caBundle)) {
            $request = $request->withOptions(['verify' => $caBundle]);
        } elseif (trim((string) ini_get('curl.cainfo')) === ''
            && trim((string) ini_get('openssl.cafile')) === ''
            && is_file(storage_path('certs/cacert.pem'))) {
            $request = $request->withOptions(['verify' => storage_path('certs/cacert.pem')]);
        }

        $response = $request->get($cleanUrl);

        if (! $response->successful()) {
            throw new InvalidArgumentException("Could not fetch URL (HTTP {$response->status()}).");
        }

        $body = (string) $response->body();
        $contentType = strtolower((string) $response->header('Content-Type'));
        $entries = [];
        $skipped = 0;

        if (str_contains($contentType, 'application/json') || str_starts_with(ltrim($body), '[') || str_starts_with(ltrim($body), '{')) {
            $decoded = json_decode($body, true);

            if (is_array($decoded)) {
                $rows = $decoded['products'] ?? $decoded['items'] ?? $decoded['data'] ?? $decoded;

                if (is_array($rows) && array_is_list($rows)) {
                    foreach (array_slice($rows, 0, 25) as $row) {
                        if (! is_array($row)) {
                            $skipped++;

                            continue;
                        }

                        $rawTitle = data_get($row, 'title.rendered') ?? data_get($row, 'title') ?? data_get($row, 'name') ?? '';
                        $rawHtml = data_get($row, 'content.rendered') ?? data_get($row, 'body_html') ?? data_get($row, 'content') ?? data_get($row, 'description') ?? '';
                        $cleanTitle = html_entity_decode(strip_tags((string) $rawTitle), ENT_QUOTES | ENT_HTML5, 'UTF-8');
                        $cleanText = $this->cleanHtmlToText((string) $rawHtml);

                        if ($cleanTitle !== '' && mb_strlen($cleanText) >= 10) {
                            $entries[] = [
                                'title' => Str::limit(trim($cleanTitle), 255, ''),
                                'content' => Str::limit($cleanText, 4000, ''),
                                'type' => $defaultType,
                                'is_shared' => $isShared,
                            ];
                        } else {
                            $skipped++;
                        }
                    }
                }
            }
        }

        if ($entries === []) {
            $pageTitle = '';
            if (preg_match('/<title[^>]*>(.*?)<\/title>/is', $body, $matches) === 1) {
                $pageTitle = trim(html_entity_decode(strip_tags($matches[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            }
            if ($pageTitle === '' && preg_match('/<h1[^>]*>(.*?)<\/h1>/is', $body, $matches) === 1) {
                $pageTitle = trim(html_entity_decode(strip_tags($matches[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            }
            if ($pageTitle === '') {
                $host = (string) (parse_url($cleanUrl, PHP_URL_HOST) ?? 'Website');
                $path = trim((string) (parse_url($cleanUrl, PHP_URL_PATH) ?? ''), '/');
                $pageTitle = $path !== '' ? "{$host} ({$path})" : $host;
            }

            $cleanText = $this->cleanHtmlToText($body);

            if (mb_strlen($cleanText) < 20) {
                throw new InvalidArgumentException('Could not extract enough readable text from that URL.');
            }

            $entries[] = [
                'title' => Str::limit($pageTitle, 255, ''),
                'content' => Str::limit($cleanText, 4000, ''),
                'type' => $defaultType,
                'is_shared' => $isShared,
            ];
        }

        $this->persistEntries(
            business: $business,
            actor: $actor,
            entries: $entries,
            format: 'website_url',
            approveImmediately: $approveImmediately,
            defaultShared: $isShared,
            extraMeta: ['source_url' => $cleanUrl],
        );

        return [
            'imported' => count($entries),
            'skipped' => $skipped,
        ];
    }

    /**
     * Persist normalized entries inside a single transaction.
     *
     * @param  array<int, array{title: string, content: string, type: KnowledgeSourceType, is_shared?: ?bool}>  $entries
     * @param  array<string, mixed>  $extraMeta
     * @return array<int, int> IDs of the created sources.
     */
    private function persistEntries(
        Business $business,
        ?User $actor,
        array $entries,
        string $format,
        bool $approveImmediately,
        bool $defaultShared,
        array $extraMeta = [],
    ): array {
        return DB::transaction(function () use ($business, $actor, $entries, $format, $approveImmediately, $defaultShared, $extraMeta): array {
            $now = now();
            $sourceIds = [];

            foreach ($entries as $entry) {
                $source = KnowledgeSource::query()->create([
                    'business_id' => $business->getKey(),
                    'type' => $entry['type'],
                    'title' => $entry['title'],
                    'is_shared' => $entry['is_shared'] ?? $defaultShared,
                    'last_verified_at' => $approveImmediately ? $now : null,
                ]);

                KnowledgeVersion::query()->create([
                    'knowledge_source_id' => $source->getKey(),
                    'version' => 1,
                    'content' => $entry['content'],
                    'metadata' => array_merge([
                        'imported' => true,
                        'import_format' => $format,
                    ], $extraMeta),
                    'is_approved' => $approveImmediately,
                    'approved_by' => $approveImmediately ? $actor?->getKey() : null,
                    'approved_at' => $approveImmediately ? $now : null,
                ]);

                $sourceIds[] = (int) $source->getKey();
            }

            return $sourceIds;
        });
    }

    /**
     * Strip HTML tags, scripts, styles, and normalize whitespace into clean plain text.
     */
    private function cleanHtmlToText(string $html): string
    {
        $stripped = preg_replace('/<(script|style|noscript|svg|nav|footer)[^>]*>.*?<\/\1>/is', ' ', $html) ?? $html;
        $text = html_entity_decode(strip_tags($stripped), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim(preg_replace('/\s+/u', ' ', $text) ?? $text);
    }

    /**
     * Detect whether the raw payload should be parsed as JSON or CSV.
     */
    private function resolveFormat(string $content, string $requested): string
    {
        $normalized = Str::lower(trim($requested));

        if ($normalized === 'csv') {
            return 'csv';
        }

        if ($normalized === 'json') {
            return 'json';
        }

        $firstChar = substr($content, 0, 1);

        return in_array($firstChar, ['[', '{'], true) ? 'json' : 'csv';
    }

    /**
     * Decode JSON arrays or objects wrapped under common collection keys.
     *
     * @return array<int, array<string, mixed>>
     */
    private function parseJson(string $raw): array
    {
        try {
            $decoded = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new InvalidArgumentException('Invalid JSON format. Check brackets, quotes, and commas.');
        }

        if (! is_array($decoded)) {
            throw new InvalidArgumentException('JSON must be an array of objects or an object containing items/faqs.');
        }

        foreach (['items', 'faqs', 'entries', 'data'] as $wrapperKey) {
            if (isset($decoded[$wrapperKey]) && is_array($decoded[$wrapperKey])) {
                $decoded = $decoded[$wrapperKey];

                break;
            }
        }

        if (! array_is_list($decoded)) {
            if ($this->extractTitle($decoded) !== '' || $this->extractContent($decoded) !== '') {
                return [$decoded];
            }

            throw new InvalidArgumentException('JSON must contain a list of FAQ/knowledge objects.');
        }

        return array_values(array_filter($decoded, fn (mixed $item): bool => is_array($item)));
    }

    /**
     * Parse CSV rows with or without a header row.
     *
     * @return array<int, array<string, mixed>>
     */
    private function parseCsv(string $raw): array
    {
        $lines = preg_split('/\r\n|\r|\n/', $raw) ?: [];
        $rows = [];

        foreach ($lines as $line) {
            if (trim($line) === '') {
                continue;
            }

            $rows[] = str_getcsv($line);
        }

        if ($rows === []) {
            return [];
        }

        $firstRowLower = array_map(fn (?string $cell): string => Str::lower(trim((string) $cell)), $rows[0]);
        $hasHeader = in_array($firstRowLower[0] ?? '', ['title', 'question', 'q', 'name', 'type', 'category'], true)
            && count($firstRowLower) >= 2;

        if (! $hasHeader) {
            return array_map(fn (array $row): array => [
                'title' => (string) ($row[0] ?? ''),
                'content' => (string) ($row[1] ?? ''),
                'type' => (string) ($row[2] ?? ''),
            ], $rows);
        }

        $headers = $firstRowLower;
        $items = [];

        foreach (array_slice($rows, 1) as $row) {
            $mapped = [];

            foreach ($headers as $index => $header) {
                if ($header !== '') {
                    $mapped[$header] = (string) ($row[$index] ?? '');
                }
            }

            $items[] = $mapped;
        }

        return $items;
    }

    /**
     * Validate and normalize one imported entry.
     *
     * @param  array<string, mixed>  $item
     * @return array{title: string, content: string, type: KnowledgeSourceType, is_shared: ?bool}|null
     */
    private function normalizeItem(array $item, KnowledgeSourceType $defaultType): ?array
    {
        $lowered = [];

        foreach ($item as $key => $value) {
            if (is_string($key)) {
                $lowered[Str::lower(trim($key))] = $value;
            }
        }

        $title = $this->extractTitle($lowered);
        $content = $this->extractContent($lowered);

        if ($title === '' || mb_strlen($content) < 3) {
            return null;
        }

        $rawType = Str::lower(trim((string) ($lowered['type'] ?? $lowered['category'] ?? '')));
        $resolvedType = KnowledgeSourceType::tryFrom($rawType) ?? $defaultType;

        $isShared = isset($lowered['is_shared'])
            ? filter_var($lowered['is_shared'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE)
            : null;

        return [
            'title' => Str::limit($title, 255, ''),
            'content' => $content,
            'type' => $resolvedType,
            'is_shared' => $isShared,
        ];
    }

    /**
     * Extract a title or question from common JSON/CSV field aliases.
     *
     * @param  array<string, mixed>  $item
     */
    private function extractTitle(array $item): string
    {
        foreach (['title', 'question', 'q', 'name'] as $key) {
            $value = trim((string) ($item[$key] ?? ''));

            if ($value !== '') {
                return $value;
            }
        }

        return '';
    }

    /**
     * Extract content or answer from common JSON/CSV field aliases.
     *
     * @param  array<string, mixed>  $item
     */
    private function extractContent(array $item): string
    {
        foreach (['content', 'answer', 'a', 'description', 'body'] as $key) {
            $value = trim((string) ($item[$key] ?? ''));

            if ($value !== '') {
                return $value;
            }
        }

        return '';
    }
}
