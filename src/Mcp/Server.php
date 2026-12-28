<?php

declare(strict_types=1);

namespace phpweb\Mcp;

/**
 * Stateless MCP server exposing the manual, over the Streamable HTTP transport.
 *
 * Revision 2026-07-28 carries the version in every request. Older clients send
 * "initialize" first: it is answered, but no session is created.
 *
 * @see https://modelcontextprotocol.io/specification/2026-07-28
 */
final class Server
{
    private const MODERN_VERSION = '2026-07-28';

    private const LEGACY_VERSIONS = ['2025-11-25', '2025-06-18', '2025-03-26'];

    private const PARSE_ERROR = -32700;

    private const INVALID_REQUEST = -32600;

    private const METHOD_NOT_FOUND = -32601;

    private const INVALID_PARAMS = -32602;

    private const HEADER_MISMATCH = -32020;

    private const UNSUPPORTED_VERSION = -32022;

    private const META_VERSION = 'io.modelcontextprotocol/protocolVersion';

    private const META_SERVER = 'io.modelcontextprotocol/serverInfo';

    private const SERVER_INFO = ['name' => 'php-manual', 'version' => '0.1.0'];

    private const INSTRUCTIONS = 'Official PHP manual, in English. Use search_manual to find the id of a page, then get_page to read it.';

    private const CACHE_TTL_MS = 3_600_000;

    private const DEFAULT_LIMIT = 10;

    private const MAX_LIMIT = 50;

    public function __construct(private readonly Manual $manual)
    {
    }

    /**
     * @param array<string, string> $headers names in lower case
     */
    public function handle(string $json, array $headers): Response
    {
        $message = json_decode($json, true);

        if ($message === null && json_last_error() !== JSON_ERROR_NONE) {
            return self::error(400, null, self::PARSE_ERROR, 'Parse error');
        }

        $method = is_array($message) ? ($message['method'] ?? null) : null;

        if (!is_array($message) || ($message['jsonrpc'] ?? null) !== '2.0' || !is_string($method)) {
            return self::error(400, null, self::INVALID_REQUEST, 'Invalid request');
        }

        if (!array_key_exists('id', $message)) {
            return new Response(202);
        }

        $id = $message['id'];
        $params = $message['params'] ?? [];

        if ((!is_string($id) && !is_int($id)) || !is_array($params)) {
            return self::error(400, null, self::INVALID_REQUEST, 'Invalid request');
        }

        $requested = $params['_meta'][self::META_VERSION] ?? null;
        $isModern = $requested !== null || $method === 'server/discover';

        $error = $isModern
            ? self::checkModernRequest($id, $method, $params, $requested, $headers)
            : self::checkLegacyRequest($id, $method, $headers);

        if ($error !== null) {
            return $error;
        }

        return match ($method) {
            'initialize' => self::initialize($id, $params),
            'ping' => self::result($id, []),
            'server/discover' => self::result($id, [
                'supportedVersions' => self::supportedVersions(),
                'capabilities' => ['tools' => new \stdClass()],
                '_meta' => [self::META_SERVER => self::SERVER_INFO],
                'instructions' => self::INSTRUCTIONS,
                'ttlMs' => self::CACHE_TTL_MS,
                'cacheScope' => 'public',
            ]),
            'tools/list' => self::result($id, [
                'tools' => self::tools(),
                'ttlMs' => self::CACHE_TTL_MS,
                'cacheScope' => 'public',
            ]),
            'tools/call' => $this->callTool($id, $params),
            default => self::error($isModern ? 404 : 200, $id, self::METHOD_NOT_FOUND, 'Method not found'),
        };
    }

    /**
     * @param array<mixed> $params
     */
    private function callTool(int|string $id, array $params): Response
    {
        $arguments = $params['arguments'] ?? [];

        if (!is_array($arguments)) {
            return self::error(200, $id, self::INVALID_PARAMS, 'Invalid arguments');
        }

        return match ($params['name'] ?? null) {
            'search_manual' => $this->searchManual($id, $arguments),
            'get_page' => $this->getPage($id, $arguments),
            default => self::error(200, $id, self::INVALID_PARAMS, 'Unknown tool'),
        };
    }

    /**
     * @param array<mixed> $arguments
     */
    private function searchManual(int|string $id, array $arguments): Response
    {
        $query = $arguments['query'] ?? null;
        $limit = $arguments['limit'] ?? self::DEFAULT_LIMIT;

        if (!is_string($query) || trim($query) === '' || strlen($query) > 200) {
            return self::text($id, 'query must be a string of 1 to 200 bytes.', true);
        }

        if (!is_int($limit) || $limit < 1 || $limit > self::MAX_LIMIT) {
            return self::text($id, sprintf('limit must be an integer between 1 and %d.', self::MAX_LIMIT), true);
        }

        $lines = [];

        foreach ($this->manual->search($query, $limit) as $entry) {
            $lines[] = sprintf('- `%s`: %s - %s', $entry['id'], $entry['name'], $entry['description']);
        }

        return self::text($id, $lines === [] ? 'No page found.' : implode("\n", $lines));
    }

    /**
     * @param array<mixed> $arguments
     */
    private function getPage(int|string $id, array $arguments): Response
    {
        $pageId = $arguments['id'] ?? null;
        $page = is_string($pageId) ? $this->manual->page($pageId) : null;

        if ($page === null) {
            return self::text($id, 'No such page. Use search_manual to find the id of a page.', true);
        }

        return self::text($id, $page);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function tools(): array
    {
        $annotations = ['readOnlyHint' => true, 'openWorldHint' => false];

        return [
            [
                'name' => 'search_manual',
                'title' => 'Search the PHP manual',
                'description' => 'Search the names and short descriptions of the pages of the PHP manual: functions, classes, methods, language reference. Returns page ids for get_page.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'query' => ['type' => 'string', 'description' => 'A name such as "array_map" or "DateTime::format", or a few keywords'],
                        'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => self::MAX_LIMIT, 'default' => self::DEFAULT_LIMIT],
                    ],
                    'required' => ['query'],
                ],
                'annotations' => $annotations,
            ],
            [
                'name' => 'get_page',
                'title' => 'Read a page of the PHP manual',
                'description' => 'Get a page of the PHP manual as Markdown.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'id' => ['type' => 'string', 'description' => 'Page id, such as "function.array-map", "class.datetime" or "language.enumerations"'],
                    ],
                    'required' => ['id'],
                ],
                'annotations' => $annotations,
            ],
        ];
    }

    /**
     * @param array<mixed> $params
     */
    private static function initialize(int|string $id, array $params): Response
    {
        $requested = $params['protocolVersion'] ?? null;

        return self::result($id, [
            'protocolVersion' => in_array($requested, self::LEGACY_VERSIONS, true) ? $requested : self::LEGACY_VERSIONS[0],
            'capabilities' => ['tools' => new \stdClass()],
            'serverInfo' => self::SERVER_INFO,
            'instructions' => self::INSTRUCTIONS,
        ]);
    }

    /**
     * @param array<mixed> $params
     * @param array<string, string> $headers
     */
    private static function checkModernRequest(int|string $id, string $method, array $params, mixed $requested, array $headers): ?Response
    {
        $expected = ['mcp-protocol-version' => $requested, 'mcp-method' => $method];

        if ($method === 'tools/call') {
            $expected['mcp-name'] = $params['name'] ?? null;
        }

        foreach ($expected as $name => $value) {
            $header = $headers[$name] ?? null;

            if ($header !== null && preg_match('/\A=\?base64\?(.*)\?=\z/', $header, $match) === 1) {
                $header = base64_decode($match[1], true);
            }

            if ($header === null || $header !== $value) {
                return self::error(400, $id, self::HEADER_MISMATCH, sprintf('The %s header is missing or does not match the request body', $name));
            }
        }

        if ($requested !== self::MODERN_VERSION) {
            return self::unsupportedVersion($id, $requested);
        }

        return null;
    }

    /**
     * @param array<string, string> $headers
     */
    private static function checkLegacyRequest(int|string $id, string $method, array $headers): ?Response
    {
        $version = $headers['mcp-protocol-version'] ?? null;

        if ($method === 'initialize' || $version === null || in_array($version, self::LEGACY_VERSIONS, true)) {
            return null;
        }

        if ($version === self::MODERN_VERSION) {
            return self::error(400, $id, self::HEADER_MISMATCH, 'The protocol version is missing from the request body');
        }

        return self::unsupportedVersion($id, $version);
    }

    private static function unsupportedVersion(int|string $id, mixed $requested): Response
    {
        return self::error(400, $id, self::UNSUPPORTED_VERSION, 'Unsupported protocol version', [
            'supported' => self::supportedVersions(),
            'requested' => $requested,
        ]);
    }

    /**
     * @return list<string>
     */
    private static function supportedVersions(): array
    {
        return [self::MODERN_VERSION, ...self::LEGACY_VERSIONS];
    }

    private static function text(int|string $id, string $text, bool $isError = false): Response
    {
        return self::result($id, [
            'content' => [['type' => 'text', 'text' => $text]],
            'isError' => $isError,
        ]);
    }

    /**
     * @param array<string, mixed> $result
     */
    private static function result(int|string $id, array $result): Response
    {
        return new Response(200, ['jsonrpc' => '2.0', 'id' => $id, 'result' => ['resultType' => 'complete'] + $result]);
    }

    /**
     * @param ?array<string, mixed> $data
     */
    private static function error(int $status, int|string|null $id, int $code, string $message, ?array $data = null): Response
    {
        $error = ['code' => $code, 'message' => $message];

        if ($data !== null) {
            $error['data'] = $data;
        }

        $body = ['jsonrpc' => '2.0', 'error' => $error];

        if ($id !== null) {
            $body['id'] = $id;
        }

        return new Response($status, $body);
    }
}
