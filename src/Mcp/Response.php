<?php

declare(strict_types=1);

namespace phpweb\Mcp;

final class Response
{
    /**
     * @param ?array<string, mixed> $body
     */
    public function __construct(
        public readonly int $status,
        public readonly ?array $body = null,
    ) {
    }
}
