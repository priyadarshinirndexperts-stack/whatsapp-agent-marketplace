<?php

namespace App\Domains\KnowledgeHub\Services;

use App\Domains\Integrations\Services\WebsiteIntegrationService;
use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Throwable;

class WebsiteCrawler
{
    public const MAX_PAGES = 10;

    private const MAX_REDIRECTS = 3;

    private const MAX_TEXT_PER_PAGE = 6000;

    private const MIN_TEXT_PER_PAGE = 80;

    /**
     * Path and link-text keywords that usually mark pages with useful business facts.
     *
     * @var array<int, string>
     */
    private const PRIORITY_KEYWORDS = [
        'service', 'pricing', 'price', 'fee', 'rate', 'package', 'plan', 'menu', 'treatment',
        'faq', 'question', 'help', 'support', 'about', 'contact', 'location', 'hour', 'timing',
        'doctor', 'team', 'staff', 'specialist', 'product', 'shop', 'collection', 'course',
        'admission', 'program', 'room', 'booking', 'appointment', 'policy', 'shipping',
        'return', 'refund', 'delivery', 'insurance', 'terms',
    ];

    /** Class or ID words that mark popups, menus and other page furniture. */
    private const CLUTTER_NAMES = '/(?:^|[\s_-])(modal|popup|pop-up|login|signin|sign-in|signup|sign-up|register|cookie|newsletter|subscribe|navbar|nav-menu|mega-menu|mobile-menu|sidebar|breadcrumbs?|related|upsells?|cross-sells?|mini-cart|widget_shopping_cart)(?:$|[\s_-])/i';

    /**
     * File extensions that are never readable HTML pages.
     *
     * @var array<int, string>
     */
    private const SKIPPED_EXTENSIONS = [
        'pdf', 'jpg', 'jpeg', 'png', 'gif', 'webp', 'svg', 'ico', 'css', 'js', 'zip', 'rar',
        'mp4', 'mp3', 'mov', 'avi', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'xml', 'json',
    ];

    public function __construct(private WebsiteIntegrationService $websiteIntegrations) {}

    /**
     * Crawl the home page plus the most informative same-site pages and return their readable text.
     *
     * @return array<int, array{url: string, title: string, text: string}>
     *
     * @throws InvalidArgumentException When the starting URL is unsafe or unreachable.
     */
    public function crawl(string $startUrl, int $maxPages = self::MAX_PAGES): array
    {
        $startUrl = $this->normalizeStartUrl($startUrl);
        $this->websiteIntegrations->validateWebhookUrl($startUrl);

        [$homeUrl, $homeResponse] = $this->fetch($startUrl);

        if (! $homeResponse instanceof Response) {
            throw new InvalidArgumentException('We could not open that website. Check the address and try again.');
        }

        $homeHtml = (string) $homeResponse->body();
        $siteHost = $this->comparableHost($homeUrl);
        $pages = [];

        $homePage = $this->toPage($homeUrl, $homeHtml);

        if ($homePage !== null) {
            $pages[] = $homePage;
        }

        $visited = [$homeUrl => true];

        foreach ($this->rankLinks($homeHtml, $homeUrl, $siteHost) as $link) {
            if (count($pages) >= $maxPages) {
                break;
            }

            if (isset($visited[$link])) {
                continue;
            }

            $visited[$link] = true;

            try {
                $this->websiteIntegrations->validateWebhookUrl($link);
                [$finalUrl, $response] = $this->fetch($link);
            } catch (Throwable) {
                continue;
            }

            if (! $response instanceof Response || $this->comparableHost($finalUrl) !== $siteHost) {
                continue;
            }

            $page = $this->toPage($finalUrl, (string) $response->body());

            if ($page !== null) {
                $pages[] = $page;
            }
        }

        if ($pages === []) {
            throw new InvalidArgumentException('We opened the website but could not find enough readable text on it.');
        }

        return $pages;
    }

    /**
     * Read specific pages again, for example the ones an earlier import could not process.
     *
     * @param  array<int, string>  $urls
     * @return array<int, array{url: string, title: string, text: string}>
     *
     * @throws InvalidArgumentException When none of the pages can be read.
     */
    public function fetchPages(array $urls): array
    {
        $pages = [];

        foreach (array_slice($urls, 0, self::MAX_PAGES) as $url) {
            try {
                $this->websiteIntegrations->validateWebhookUrl($url);
                [$finalUrl, $response] = $this->fetch($url);
            } catch (Throwable) {
                continue;
            }

            $page = $response instanceof Response ? $this->toPage($finalUrl, (string) $response->body()) : null;

            if ($page !== null) {
                $pages[] = $page;
            }
        }

        if ($pages === []) {
            throw new InvalidArgumentException('We could not open those pages again. Please check your website and try later.');
        }

        return $pages;
    }

    /**
     * Strip HTML tags, scripts, styles, and navigation and normalize whitespace into plain text.
     */
    public function htmlToText(string $html): string
    {
        $html = $this->removePageClutter($html);
        $stripped = preg_replace('/<(script|style|noscript|svg|nav|template|iframe)[^>]*>.*?<\/\1>/is', ' ', $html) ?? $html;
        $stripped = preg_replace('/<!--.*?-->/s', ' ', $stripped) ?? $stripped;
        $stripped = preg_replace('/<(br|\/p|\/div|\/li|\/h[1-6]|\/tr)[^>]*>/i', "$0\n", $stripped) ?? $stripped;
        $text = html_entity_decode(strip_tags($stripped), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = preg_replace('/[ \t\x{00A0}]+/u', ' ', $text) ?? $text;
        $text = preg_replace('/\s*\n\s*/u', "\n", $text) ?? $text;

        return trim($text);
    }

    /**
     * Remove menus, popups, login forms, sidebars and related-product blocks, which are not facts about the page.
     *
     * A block holding most of the page's text is kept, because some sites wrap everything in a form or a
     * container with a misleading class name.
     */
    private function removePageClutter(string $html): string
    {
        if (trim($html) === '') {
            return $html;
        }

        $document = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        $loaded = $document->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        if (! $loaded) {
            return $html;
        }

        $xpath = new DOMXPath($document);

        foreach (iterator_to_array($xpath->query('//script|//style|//noscript|//svg|//template|//iframe')) as $node) {
            $node->parentNode?->removeChild($node);
        }

        $totalLength = mb_strlen(trim((string) $document->documentElement?->textContent));
        $candidates = $xpath->query('//nav|//aside|//form|//dialog|//select|//button|//*[@role="dialog" or @role="navigation" or @aria-modal="true"]|//*[@class or @id]');

        foreach (iterator_to_array($candidates) as $node) {
            if (! $node instanceof DOMElement || in_array($node->nodeName, ['html', 'body', 'main', 'article'], true)) {
                continue;
            }

            $isClutterTag = in_array($node->nodeName, ['nav', 'aside', 'form', 'dialog', 'select', 'button'], true)
                || in_array($node->getAttribute('role'), ['dialog', 'navigation'], true)
                || $node->getAttribute('aria-modal') === 'true';
            $isClutterName = preg_match(self::CLUTTER_NAMES, $node->getAttribute('class').' '.$node->getAttribute('id')) === 1;

            if (($isClutterTag || $isClutterName) && mb_strlen(trim($node->textContent)) <= $totalLength * 0.5) {
                $node->parentNode?->removeChild($node);
            }
        }

        return (string) $document->saveHTML($document->documentElement);
    }

    /**
     * Fetch a URL, following a small number of redirects and validating every hop.
     *
     * @return array{0: string, 1: ?Response}
     */
    private function fetch(string $url): array
    {
        $currentUrl = $url;

        for ($hop = 0; $hop <= self::MAX_REDIRECTS; $hop++) {
            $response = $this->httpClient()->get($currentUrl);

            if ($response->redirect()) {
                $location = (string) $response->header('Location');
                $nextUrl = $this->resolveUrl($location, $currentUrl);

                if ($nextUrl === null) {
                    return [$currentUrl, null];
                }

                $this->websiteIntegrations->validateWebhookUrl($nextUrl);
                $currentUrl = $nextUrl;

                continue;
            }

            $contentType = strtolower((string) $response->header('Content-Type'));

            if (! $response->successful() || ($contentType !== '' && ! str_contains($contentType, 'html'))) {
                return [$currentUrl, null];
            }

            return [$currentUrl, $response];
        }

        return [$currentUrl, null];
    }

    /**
     * Turn fetched HTML into a page record, or null when it holds too little text.
     *
     * @return array{url: string, title: string, text: string}|null
     */
    private function toPage(string $url, string $html): ?array
    {
        $text = $this->htmlToText($html);

        if (mb_strlen($text) < self::MIN_TEXT_PER_PAGE) {
            return null;
        }

        return [
            'url' => $url,
            'title' => $this->extractTitle($html, $url),
            'text' => Str::limit($text, self::MAX_TEXT_PER_PAGE, ''),
        ];
    }

    /**
     * Collect same-site links from a page and order them so informative pages are crawled first.
     *
     * @return array<int, string>
     */
    private function rankLinks(string $html, string $baseUrl, string $siteHost): array
    {
        preg_match_all('/<a\s[^>]*href\s*=\s*["\']([^"\']+)["\'][^>]*>(.*?)<\/a>/is', $html, $matches, PREG_SET_ORDER);

        $scores = [];

        foreach ($matches as $match) {
            $resolved = $this->resolveUrl(html_entity_decode($match[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'), $baseUrl);

            if ($resolved === null || $this->comparableHost($resolved) !== $siteHost || $this->hasSkippedExtension($resolved)) {
                continue;
            }

            $haystack = Str::lower(((string) parse_url($resolved, PHP_URL_PATH)).' '.strip_tags($match[2]));
            $score = 0;

            foreach (self::PRIORITY_KEYWORDS as $keyword) {
                if (str_contains($haystack, $keyword)) {
                    $score++;
                }
            }

            $scores[$resolved] = max($scores[$resolved] ?? 0, $score);
        }

        arsort($scores);

        return array_keys($scores);
    }

    /**
     * Resolve an href against the page it appeared on, returning null for non-web links.
     */
    private function resolveUrl(string $href, string $baseUrl): ?string
    {
        $href = trim($href);

        if ($href === '' || str_starts_with($href, '#') || preg_match('/^(mailto|tel|javascript|data|whatsapp|sms):/i', $href) === 1) {
            return null;
        }

        $base = parse_url($baseUrl);
        $scheme = (string) ($base['scheme'] ?? 'https');
        $host = (string) ($base['host'] ?? '');
        $origin = $scheme.'://'.$host.(isset($base['port']) ? ':'.$base['port'] : '');

        if (preg_match('/^https?:\/\//i', $href) === 1) {
            $absolute = $href;
        } elseif (str_starts_with($href, '//')) {
            $absolute = $scheme.':'.$href;
        } elseif (str_starts_with($href, '/')) {
            $absolute = $origin.$href;
        } else {
            $basePath = (string) ($base['path'] ?? '/');
            $directory = str_ends_with($basePath, '/') ? $basePath : (dirname($basePath) === '\\' ? '/' : rtrim(dirname($basePath), '/').'/');
            $absolute = $origin.$directory.$href;
        }

        $absolute = (string) preg_replace('/#.*$/', '', $absolute);

        return filter_var($absolute, FILTER_VALIDATE_URL) !== false ? $absolute : null;
    }

    /**
     * Read the page title, falling back to the first heading or the URL path.
     */
    private function extractTitle(string $html, string $url): string
    {
        foreach (['/<title[^>]*>(.*?)<\/title>/is', '/<h1[^>]*>(.*?)<\/h1>/is'] as $pattern) {
            if (preg_match($pattern, $html, $matches) === 1) {
                $title = trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($matches[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8')) ?? '');

                if ($title !== '') {
                    return Str::limit($title, 200, '');
                }
            }
        }

        $path = trim((string) parse_url($url, PHP_URL_PATH), '/');

        return $path !== '' ? Str::headline(basename($path)) : (string) parse_url($url, PHP_URL_HOST);
    }

    /**
     * Add a scheme when the client pastes a bare domain such as "myclinic.com".
     */
    private function normalizeStartUrl(string $url): string
    {
        $url = trim($url);

        if ($url !== '' && preg_match('/^[a-z][a-z0-9+.\-]*:\/\//i', $url) !== 1) {
            $url = 'https://'.$url;
        }

        return $url;
    }

    /**
     * Host used to decide whether two URLs belong to the same website, ignoring "www.".
     */
    private function comparableHost(string $url): string
    {
        return (string) preg_replace('/^www\./', '', Str::lower((string) parse_url($url, PHP_URL_HOST)));
    }

    private function hasSkippedExtension(string $url): bool
    {
        $extension = Str::lower(pathinfo((string) parse_url($url, PHP_URL_PATH), PATHINFO_EXTENSION));

        return $extension !== '' && in_array($extension, self::SKIPPED_EXTENSIONS, true);
    }

    /**
     * Build an HTTP client that never follows redirects on its own and honours the CA bundle fallback.
     */
    private function httpClient(): PendingRequest
    {
        $request = Http::timeout(10)
            ->withoutRedirecting()
            ->withUserAgent('Mozilla/5.0 (compatible; KnowledgeHubBot/1.0)')
            ->accept('text/html,application/xhtml+xml');

        $caBundle = trim((string) config('whatsapp.ca_bundle'));

        if ($caBundle !== '' && is_file($caBundle)) {
            return $request->withOptions(['verify' => $caBundle]);
        }

        if (trim((string) ini_get('curl.cainfo')) === ''
            && trim((string) ini_get('openssl.cafile')) === ''
            && is_file(storage_path('certs/cacert.pem'))) {
            return $request->withOptions(['verify' => storage_path('certs/cacert.pem')]);
        }

        return $request;
    }
}
