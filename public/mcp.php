<?php

declare(strict_types=1);

/*
 * Proof of concept: MCP endpoint giving access to the English manual as Markdown.
 *
 * prepend.inc is not included on purpose, as nothing here depends on the
 * language, the cookies or the layout of the website.
 */

use phpweb\Mcp\Manual;
use phpweb\Mcp\Server;
use phpweb\ProjectGlobals;

require_once __DIR__ . '/../src/autoload.php';

const MAX_BODY_SIZE = 65536;

header('Cache-Control: no-store');

// The specification requires rejecting unknown origins. MCP clients that are
// not running in a browser do not send this header.
$origin = $_SERVER['HTTP_ORIGIN'] ?? null;

if ($origin !== null && preg_match('#\Ahttps://([a-z0-9-]+\.)*php\.net\z#', $origin) !== 1) {
    http_response_code(403);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    exit;
}

$json = file_get_contents('php://input', length: MAX_BODY_SIZE + 1);

if ($json === false || strlen($json) > MAX_BODY_SIZE) {
    http_response_code(413);
    exit;
}

$headers = [];

foreach (['mcp-protocol-version', 'mcp-method', 'mcp-name'] as $name) {
    $value = $_SERVER['HTTP_' . strtoupper(str_replace('-', '_', $name))] ?? null;

    if (is_string($value)) {
        $headers[$name] = $value;
    }
}

$server = new Server(new Manual(ProjectGlobals::getPublicRoot() . '/manual/en'));
$response = $server->handle($json, $headers);

http_response_code($response->status);

if ($response->body !== null) {
    header('Content-Type: application/json');
    echo json_encode($response->body, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
}
