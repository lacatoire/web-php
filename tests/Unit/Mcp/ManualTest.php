<?php

declare(strict_types=1);

namespace phpweb\Test\Unit\Mcp;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use phpweb\Mcp\Manual;

#[CoversClass(Manual::class)]
final class ManualTest extends TestCase
{
    /**
     * @param list<string> $expected
     */
    #[DataProvider('provideQuery')]
    public function testSearch(string $query, array $expected): void
    {
        $manual = new Manual(__DIR__ . '/fixtures');

        self::assertSame($expected, array_column($manual->search($query, 10), 'id'));
    }

    /**
     * @return iterable<string, array{string, list<string>}>
     */
    public static function provideQuery(): iterable
    {
        yield 'exact name first' => ['strlen', ['function.strlen', 'function.mb-strlen']];
        yield 'call syntax' => ['StrLen()', ['function.strlen', 'function.mb-strlen']];
        yield 'method' => ['DateTimeInterface::format', ['datetime.format']];
        yield 'question' => ['how to sort an array by key?', ['function.ksort', 'arrayobject.ksort']];
        yield 'only stop words' => ['how to', []];
        yield 'no match' => ['nothing', []];
    }

    public function testSearchLimit(): void
    {
        self::assertCount(1, (new Manual(__DIR__ . '/fixtures'))->search('strlen', 1));
    }

    public function testPage(): void
    {
        self::assertStringStartsWith('# strlen', (string) (new Manual(__DIR__ . '/fixtures'))->page('function.strlen'));
    }

    #[DataProvider('provideInvalidId')]
    public function testInvalidPage(string $id): void
    {
        self::assertNull((new Manual(__DIR__ . '/fixtures'))->page($id));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideInvalidId(): iterable
    {
        yield 'unknown' => ['function.unknown'];
        yield 'empty' => [''];
        yield 'parent directory' => ['../fixtures/function.strlen'];
        yield 'dots' => ['..'];
        yield 'null byte' => ["function.strlen\0"];
        yield 'new line' => ["function.strlen\n"];
    }
}
