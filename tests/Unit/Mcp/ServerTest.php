<?php

declare(strict_types=1);

namespace phpweb\Test\Unit\Mcp;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use phpweb\Mcp\Manual;
use phpweb\Mcp\Response;
use phpweb\Mcp\Server;

#[CoversClass(Server::class)]
#[CoversClass(Response::class)]
#[UsesClass(Manual::class)]
final class ServerTest extends TestCase
{
    public function testLegacyHandshake(): void
    {
        $response = self::send('initialize', ['protocolVersion' => '2025-06-18']);

        self::assertSame(200, $response->status);
        self::assertSame('2025-06-18', $response->body['result']['protocolVersion']);
        self::assertSame(202, self::server()->handle('{"jsonrpc":"2.0","method":"notifications/initialized"}', [])->status);
    }

    public function testLegacyHandshakeWithUnknownVersion(): void
    {
        self::assertSame('2025-11-25', self::send('initialize', ['protocolVersion' => '2024-01-01'])->body['result']['protocolVersion']);
    }

    public function testDiscover(): void
    {
        $response = self::sendModern('server/discover');

        self::assertSame(200, $response->status);
        self::assertContains('2026-07-28', $response->body['result']['supportedVersions']);
    }

    public function testListTools(): void
    {
        $tools = self::sendModern('tools/list')->body['result']['tools'];

        self::assertSame(['search_manual', 'get_page'], array_column($tools, 'name'));
    }

    public function testCallTools(): void
    {
        $search = self::sendModern('tools/call', ['name' => 'search_manual', 'arguments' => ['query' => 'strlen']]);
        $page = self::send('tools/call', ['name' => 'get_page', 'arguments' => ['id' => 'function.strlen']]);

        self::assertStringStartsWith('- `function.strlen`: strlen - Get string length', $search->body['result']['content'][0]['text']);
        self::assertStringStartsWith('# strlen', $page->body['result']['content'][0]['text']);
        self::assertFalse($page->body['result']['isError']);
    }

    /**
     * @param array<string, mixed> $arguments
     */
    #[DataProvider('provideInvalidArguments')]
    public function testInvalidArguments(string $tool, array $arguments): void
    {
        self::assertTrue(self::send('tools/call', ['name' => $tool, 'arguments' => $arguments])->body['result']['isError']);
    }

    /**
     * @return iterable<string, array{string, array<string, mixed>}>
     */
    public static function provideInvalidArguments(): iterable
    {
        yield 'missing query' => ['search_manual', []];
        yield 'query is not a string' => ['search_manual', ['query' => ['a']]];
        yield 'query is too long' => ['search_manual', ['query' => str_repeat('a', 201)]];
        yield 'limit is too high' => ['search_manual', ['query' => 'a', 'limit' => 51]];
        yield 'unknown page' => ['get_page', ['id' => 'function.unknown']];
        yield 'id is not a string' => ['get_page', ['id' => 1]];
    }

    #[DataProvider('provideInvalidMessage')]
    public function testInvalidMessage(string $json, int $code): void
    {
        $response = self::server()->handle($json, []);

        self::assertSame(400, $response->status);
        self::assertSame($code, $response->body['error']['code']);
    }

    /**
     * @return iterable<string, array{string, int}>
     */
    public static function provideInvalidMessage(): iterable
    {
        yield 'not JSON' => ['{', -32700];
        yield 'empty body' => ['', -32700];
        yield 'null' => ['null', -32600];
        yield 'batch' => ['[{"jsonrpc":"2.0","id":1,"method":"ping"}]', -32600];
        yield 'null id' => ['{"jsonrpc":"2.0","id":null,"method":"ping"}', -32600];
        yield 'params is not an object' => ['{"jsonrpc":"2.0","id":1,"method":"ping","params":1}', -32600];
    }

    public function testHeaderMismatch(): void
    {
        $params = ['_meta' => ['io.modelcontextprotocol/protocolVersion' => '2026-07-28']];
        $response = self::send('tools/list', $params, ['mcp-protocol-version' => '2026-07-28', 'mcp-method' => 'tools/call']);

        self::assertSame(400, $response->status);
        self::assertSame(-32020, $response->body['error']['code']);
    }

    public function testUnsupportedVersion(): void
    {
        $response = self::sendModern('tools/list', [], '1900-01-01');

        self::assertSame(400, $response->status);
        self::assertSame(-32022, $response->body['error']['code']);
        self::assertSame('1900-01-01', $response->body['error']['data']['requested']);
    }

    public function testUnknownMethod(): void
    {
        self::assertSame(404, self::sendModern('unknown')->status);
        self::assertSame(-32601, self::send('unknown')->body['error']['code']);
    }

    private static function server(): Server
    {
        return new Server(new Manual(__DIR__ . '/fixtures'));
    }

    /**
     * @param array<string, mixed> $params
     * @param array<string, string> $headers
     */
    private static function send(string $method, array $params = [], array $headers = []): Response
    {
        return self::server()->handle(
            json_encode(['jsonrpc' => '2.0', 'id' => 1, 'method' => $method, 'params' => $params], JSON_THROW_ON_ERROR),
            $headers,
        );
    }

    /**
     * @param array<string, mixed> $params
     */
    private static function sendModern(string $method, array $params = [], string $version = '2026-07-28'): Response
    {
        $headers = ['mcp-protocol-version' => $version, 'mcp-method' => $method];

        if (isset($params['name'])) {
            $headers['mcp-name'] = $params['name'];
        }

        return self::send($method, $params + ['_meta' => ['io.modelcontextprotocol/protocolVersion' => $version]], $headers);
    }
}
