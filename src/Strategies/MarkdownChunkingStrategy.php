<?php

declare(strict_types=1);

namespace Droath\Vocalize\Strategies;

use Closure;
use Illuminate\Support\Str;
use Illuminate\Pipeline\Pipeline;
use Droath\Vocalize\Contracts\ChunkingStrategy;

/**
 * Markdown-Aware Chunking Strategy
 *
 * Preserves markdown structure during text chunking by protecting code blocks,
 * links, and other markdown elements. Uses Laravel's Pipeline pattern to process
 * text through multiple stages: preservation, splitting, and restoration.
 *
 * This strategy is ideal for markdown content where maintaining structure is
 * critical for proper rendering after synthesis.
 */
class MarkdownChunkingStrategy implements ChunkingStrategy
{
    /**
     * Default chunk overlap percentage (10% of chunk size)
     */
    private const OVERLAP_PERCENTAGE = 0.1;

    /**
     * Split markdown text into chunks while preserving structure
     *
     * Uses Laravel Pipeline to process markdown through stages:
     * 1. Preserve markdown elements (code blocks, links)
     * 2. Split by markdown sections (headers, paragraphs)
     * 3. Chunk by length with overlap
     * 4. Restore preserved elements
     *
     * @param string $text The markdown text to be chunked
     * @param int $limit The maximum character length per chunk (from provider)
     *
     * @return array<int, string> Array of markdown chunks, each within the limit
     *
     * @example
     * $strategy = new MarkdownChunkingStrategy();
     * $text = '# Title\n\nParagraph with `code`.';
     * $chunks = $strategy->chunk($text, 100);
     * // Preserves markdown structure across chunks
     */
    public function chunk(string $text, int $limit): array
    {
        if (mb_strlen($text) <= $limit) {
            return [$text];
        }

        [$sections, $preserved] = $this->chunkInitialize($text);

        $overlap = (int) ($limit * self::OVERLAP_PERCENTAGE);

        return $this->chunkMarkdownLengthStrategy(
            $sections,
            $limit,
            $overlap,
            $preserved
        );
    }

    /**
     * Initialize markdown chunking by preserving elements and splitting sections
     *
     * @param string $text The markdown text
     *
     * @return array{0: array<int, string>, 1: array<string, string>}
     */
    protected function chunkInitialize(string $text): array
    {
        $preserved = [];

        $text = $this->preserveMarkdownElements($text, $preserved);

        $sections = array_filter(preg_split(
            '/(#+\s+.*|\n{2,})/',
            $text,
            -1,
            PREG_SPLIT_DELIM_CAPTURE
        ));

        return [$sections, $preserved];
    }

    /**
     * Chunk markdown using length-based strategy with pipeline
     *
     * @param array<int, string> $sections The markdown sections
     * @param int $chunkSize The maximum chunk size
     * @param int $chunkOverlap The overlap between chunks
     * @param array<string, string> $preserved The preserved elements
     *
     * @return array<int, string> The chunked markdown
     */
    protected function chunkMarkdownLengthStrategy(
        array $sections,
        int $chunkSize,
        int $chunkOverlap,
        array $preserved = []
    ): array {
        return app(Pipeline::class)
            ->send($sections)
            ->through([
                $this->splitMarkdownByLength($chunkSize),
                $this->splitMarkdownOverlapByLength($chunkOverlap, $chunkSize),
                $this->restoreMarkdownElements($preserved),
            ])
            ->thenReturn();
    }

    /**
     * Create pipeline stage to split markdown by length
     *
     * @param int $chunkSize The maximum chunk size
     */
    protected function splitMarkdownByLength(int $chunkSize): Closure
    {
        return static function ($sections, Closure $next) use ($chunkSize) {
            $chunks = [];
            $currentChunk = '';

            foreach ($sections as $section) {
                if ($currentChunk === '') {
                    if (mb_strlen($section) > $chunkSize) {
                        $offset = 0;
                        while ($offset < mb_strlen($section)) {
                            $chunks[] = mb_substr($section, $offset, $chunkSize);
                            $offset += $chunkSize;
                        }
                    } else {
                        $currentChunk = $section;
                    }

                    continue;
                }

                $combined = $currentChunk.$section;
                if (mb_strlen($combined) > $chunkSize) {
                    $chunks[] = $currentChunk;

                    if (mb_strlen($section) > $chunkSize) {
                        $offset = 0;
                        while ($offset < mb_strlen($section)) {
                            $chunks[] = mb_substr($section, $offset, $chunkSize);
                            $offset += $chunkSize;
                        }
                        $currentChunk = '';
                    } else {
                        $currentChunk = $section;
                    }
                } else {
                    $currentChunk = $combined;
                }
            }

            if ($currentChunk !== '') {
                $chunks[] = $currentChunk;
            }

            return $next($chunks);
        };
    }

    /**
     * Create pipeline stage to add overlap between chunks
     *
     * @param int $chunkOverlap The overlap size in characters
     * @param int $chunkSize The maximum chunk size to enforce
     */
    protected function splitMarkdownOverlapByLength(int $chunkOverlap, int $chunkSize): Closure
    {
        return static function (array $chunks, Closure $next) use ($chunkOverlap, $chunkSize) {
            $count = count($chunks);

            for ($i = 1; $i < $count; $i++) {
                $overlap = mb_substr($chunks[$i - 1], -$chunkOverlap);
                $combined = $overlap.$chunks[$i];

                if (mb_strlen($combined) <= $chunkSize) {
                    $chunks[$i] = $combined;
                }
            }

            return $next($chunks);
        };
    }

    /**
     * Create pipeline stage to restore preserved markdown elements
     *
     * @param array<string, string> $preserved The preserved elements
     */
    protected function restoreMarkdownElements(array $preserved): Closure
    {
        return static function (array $chunks, Closure $next) use ($preserved) {
            $chunks = array_map(static function ($chunk) use ($preserved) {
                return Str::replace(
                    array_keys($preserved),
                    array_values($preserved),
                    $chunk
                );
            }, $chunks);

            return $next($chunks);
        };
    }

    /**
     * Preserve specific markdown elements by replacing with unique keys
     *
     * Scans markdown for code blocks and links, replacing them with unique
     * placeholder keys. Original elements are stored for later restoration.
     *
     * @param string $markdown The markdown content
     * @param array<string, string> $preserved Reference to preservation array
     *
     * @return string The markdown with elements replaced
     */
    protected function preserveMarkdownElements(
        string $markdown,
        array &$preserved = []
    ): string {
        $patterns = [
            'CB' => '/```[\s\S]*?```/',  // Code blocks
            'LK' => '/(?:\[(.+)\])\((https?:\/\/.+)\)/',  // Links
        ];

        foreach ($patterns as $prefix => $pattern) {
            $markdown = Str::replaceMatches(
                $pattern,
                static function ($match) use (&$preserved, $prefix) {
                    $key = $prefix.count($preserved);
                    $preserved[$key] = $match[0];

                    return $key;
                },
                $markdown
            );
        }

        return $markdown;
    }
}
