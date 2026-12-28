<?php

declare(strict_types=1);

namespace phpweb\Mcp;

/**
 * Read-only access to the Markdown pages and the search index of one manual.
 */
final class Manual
{
    private const STOP_WORDS = ['a', 'an', 'and', 'by', 'do', 'for', 'from', 'how', 'in', 'is', 'of', 'on', 'or', 'php', 'the', 'to', 'with'];

    public function __construct(private readonly string $directory)
    {
    }

    /**
     * @return list<array{id: string, name: string, description: string}>
     */
    public function search(string $query, int $limit): array
    {
        $needle = self::normalize($query);
        $words = array_diff(preg_split('/[\s,;?!]+/', $needle, -1, PREG_SPLIT_NO_EMPTY) ?: [], self::STOP_WORDS);

        if ($words === []) {
            return [];
        }

        $matches = [];

        foreach ($this->index() as $entry) {
            $name = self::normalize($entry['name']);
            $description = strtolower($entry['description']);
            $matched = 0;
            $isInName = false;

            foreach ($words as $word) {
                if (str_contains($name, $word)) {
                    $matched++;
                    $isInName = true;
                } elseif (str_contains($description, $word)) {
                    $matched++;
                }
            }

            if ($matched === 0) {
                continue;
            }

            // Best first: the exact name, then the most words found, then the
            // words found in the name, then the shortest name.
            $matches[] = [[$name !== $needle, -$matched, !$isInName, strlen($name), $name], $entry];
        }

        usort($matches, static fn (array $a, array $b): int => $a[0] <=> $b[0]);

        return array_column(array_slice($matches, 0, $limit), 1);
    }

    /**
     * Returns the Markdown of a page, or null if there is no such page.
     */
    public function page(string $id): ?string
    {
        $id = strtolower($id);

        // The id comes from the client: no slash, so it cannot leave the directory.
        if (preg_match('/\A[a-z0-9][a-z0-9._-]*\z/', $id) !== 1) {
            return null;
        }

        $file = $this->directory . '/' . $id . '.md';
        $content = is_file($file) ? file_get_contents($file) : false;

        return $content === false ? null : $content;
    }

    private static function normalize(string $name): string
    {
        return str_replace('()', '', strtolower(trim($name)));
    }

    /**
     * @return list<array{id: string, name: string, description: string}>
     */
    private function index(): array
    {
        $json = file_get_contents($this->directory . '/search-combined.json');

        if ($json === false) {
            throw new \RuntimeException('The search index of the manual is missing.');
        }

        $entries = [];

        foreach (json_decode($json, true, flags: JSON_THROW_ON_ERROR) as $entry) {
            $entries[] = [
                'id' => $entry['id'],
                'name' => $entry['name'],
                'description' => $entry['description'],
            ];
        }

        return $entries;
    }
}
