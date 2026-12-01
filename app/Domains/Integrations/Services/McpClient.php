<?php

namespace App\Domains\Integrations\Services;

use App\Domains\Integrations\Exceptions\McpException;
use App\Domains\Integrations\Models\McpConnection;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;

/**
 * Minimal Model Context Protocol client for online servers using the Streamable HTTP transport.
 */
class McpClient
{
    private const PROTOCOL_VERSION = '2025-06-18';

    private const MAX_RESPONSE_BYTES = 1_000_000;

    private const MAX_TOOL_PAGES = 10;

    private const MAX_TOOLS = 100;

    public function __construct(private WebsiteIntegrationService $websiteIntegrations) {}

    /**
     * Refuse server addresses the app must not call, such as its own machine or private networks.
     *
     * Local servers are allowed only for testing, when services.mcp.allow_local_servers is on outside production.
     *
     * @throws InvalidArgumentException
     */
    public function validateServerUrl(string $url): void
    {
        if ($this->allowsLocalServers()) {
            $parsed = parse_url(trim($url));

            if (! is_array($parsed)
                || ! in_array(strtolower((string) ($parsed['scheme'] ?? '')), ['http', 'https'], true)
                || ($parsed['host'] ?? '') === ''
                || isset($parsed['user'])
                || isset($parsed['pass'])) {
                throw new InvalidArgumentException('Enter a valid MCP server address that starts with http:// or https://.');
            }

            return;
        }

        $this->websiteIntegrations->validateWebhookUrl($url);
    }

    public function allowsLocalServers(): bool
    {
        return (bool) config('services.mcp.allow_local_servers') && ! app()->isProduction();
    }

    /**
     * The tools the server offers.
     *
     * @return array<int, array{name: string, description: string, input_schema: array<string, mixed>, read_only_hint: bool}>
     *
     * @throws McpException
     */
    public function listTools(McpConnection $connection): array
    {
        $headers = $this->initialize($connection);
        $tools = [];
        $cursor = null;

        for ($page = 0; $page < self::MAX_TOOL_PAGES; $page++) {
            $result = $this->request($connection, 'tools/list', $cursor !== null ? ['cursor' => $cursor] : [], $headers);

            foreach ((array) ($result['tools'] ?? []) as $tool) {
                $name = is_array($tool) ? trim((string) ($tool['name'] ?? '')) : '';

                if ($name === '' || mb_strlen($name) > 128 || count($tools) >= self::MAX_TOOLS) {
                    continue;
                }

                $tools[] = [
                    'name' => $name,
                    'description' => mb_substr(trim((string) ($tool['description'] ?? '')), 0, 1000),
                    'input_schema' => is_array($tool['inputSchema'] ?? null) ? $tool['inputSchema'] : ['type' => 'object'],
                    'read_only_hint' => (bool) data_get($tool, 'annotations.readOnlyHint', false),
                ];
            }

            $cursor = $result['nextCursor'] ?? null;

            if (! is_string($cursor) || $cursor === '') {
                break;
            }
        }

        return $tools;
    }

    /**
     * Run one tool.
     *
     * @param  array<string, mixed>  $arguments
     * @return array{is_error: bool, text: string}
     *
     * @throws McpException When the server cannot be reached; the tool may or may not have run.
     */
    public function callTool(McpConnection $connection, string $name, array $arguments): array
    {
        $headers = $this->initialize($connection);
        $result = $this->request($connection, 'tools/call', [
            'name' => $name,
            'arguments' => $arguments === [] ? new \stdClass : $arguments,
        ], $headers);

        $text = collect((array) ($result['content'] ?? []))
            ->filter(fn (mixed $block): bool => is_array($block) && ($block['type'] ?? '') === 'text')
            ->map(fn (array $block): string => (string) ($block['text'] ?? ''))
            ->implode("\n");

        if (trim($text) === '' && isset($result['structuredContent'])) {
            $text = (string) json_encode($result['structuredContent'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        }

        return ['is_error' => (bool) ($result['isError'] ?? false), 'text' => trim($text)];
    }

    /**
     * Start a session and return the headers later requests must carry.
     *
     * @return array<string, string>
     */
    private function initialize(McpConnection $connection): array
    {
        try {
            $this->validateServerUrl($connection->url);
        } catch (InvalidArgumentException) {
            throw new McpException('Enter a public MCP server address that starts with https://.');
        }

        $response = $this->send($connection, [
            'jsonrpc' => '2.0',
            'id' => 1,
            'method' => 'initialize',
            'params' => [
                'protocolVersion' => self::PROTOCOL_VERSION,
                'capabilities' => new \stdClass,
                'clientInfo' => ['name' => 'whatsapp-agent', 'version' => '1.0'],
            ],
        ], []);

        $result = $this->decode($response, 1);

        $headers = array_filter([
            'MCP-Protocol-Version' => (string) ($result['protocolVersion'] ?? self::PROTOCOL_VERSION),
            'Mcp-Session-Id' => (string) $response->header('Mcp-Session-Id'),
        ]);

        $this->send($connection, ['jsonrpc' => '2.0', 'method' => 'notifications/initialized'], $headers);

        return $headers;
    }

    /**
     * @param  array<string, mixed>  $params
     * @param  array<string, string>  $headers
     * @return array<string, mixed>
     */
    private function request(McpConnection $connection, string $method, array $params, array $headers): array
    {
        $id = random_int(2, 1_000_000);

        $response = $this->send($connection, [
            'jsonrpc' => '2.0',
            'id' => $id,
            'method' => $method,
            'params' => $params === [] ? new \stdClass : $params,
        ], $headers);

        return $this->decode($response, $id);
    }

    /**
     * @param  array<string, mixed>  $message
     * @param  array<string, string>  $headers
     */
    private function send(McpConnection $connection, array $message, array $headers): Response
    {
        try {
            $response = $this->httpClient($connection)->withHeaders($headers)->post($connection->url, $message);
        } catch (ConnectionException) {
            throw new McpException('The MCP server did not respond.');
        }

        if ($response->status() === 401 || $response->status() === 403) {
            throw new McpException('The MCP server rejected the access key.');
        }

        if (! $response->successful()) {
            throw new McpException("The MCP server returned an error (HTTP {$response->status()}).");
        }

        return $response;
    }

    /**
     * Read the JSON-RPC reply, sent either as plain JSON or as a server-sent event stream.
     *
     * @return array<string, mixed>
     */
    private function decode(Response $response, int $id): array
    {
        $body = (string) $response->body();

        if (strlen($body) > self::MAX_RESPONSE_BYTES) {
            throw new McpException('The MCP server sent too much data.');
        }

        $messages = [];

        if (str_contains(strtolower((string) $response->header('Content-Type')), 'text/event-stream')) {
            foreach (preg_split('/\r\n\r\n|\n\n|\r\r/', $body) ?: [] as $event) {
                preg_match_all('/^data: ?(.*)$/m', $event, $lines);
                $messages[] = json_decode(implode("\n", array_map('rtrim', $lines[1])), true);
            }
        } else {
            $messages[] = json_decode($body, true);
        }

        foreach ($messages as $message) {
            if (! is_array($message) || ($message['id'] ?? null) !== $id) {
                continue;
            }

            if (isset($message['error'])) {
                throw new McpException('The MCP server reported: '.mb_substr((string) data_get($message, 'error.message', 'unknown error'), 0, 200));
            }

            return (array) ($message['result'] ?? []);
        }

        throw new McpException('The MCP server reply was not understood. It must be an MCP server using HTTP.');
    }

    private function httpClient(McpConnection $connection): PendingRequest
    {
        $request = Http::asJson()
            ->withHeaders(['Accept' => 'application/json, text/event-stream'])
            ->withoutRedirecting()
            ->timeout(20);

        if ((string) $connection->access_token !== '') {
            $request = $request->withToken((string) $connection->access_token);
        }

        $caBundle = trim((string) config('whatsapp.ca_bundle'));

        if ($caBundle === '' && trim((string) ini_get('curl.cainfo')) === '' && trim((string) ini_get('openssl.cafile')) === '') {
            $caBundle = storage_path('certs/cacert.pem');
        }

        return $caBundle !== '' && is_file($caBundle) ? $request->withOptions(['verify' => $caBundle]) : $request;
    }
}
