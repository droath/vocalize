<?php

declare(strict_types=1);

namespace Droath\Vocalize\Strategies;

use Droath\Vocalize\Contracts\ChunkingStrategy;

/**
 * Character-Based Chunking Strategy
 *
 * Provides simple substring splitting as a fallback strategy. This is the least
 * intelligent approach but guarantees compliance with character limits. It splits
 * text at hard character boundaries without regard for sentence structure.
 *
 * Uses mb_substr() for proper multibyte character support, ensuring compatibility
 * with UTF-8 and other multibyte encodings.
 */
class CharacterChunkingStrategy implements ChunkingStrategy
{
    /**
     * Split text into fixed-length character chunks
     *
     * Splits text at character boundaries using mb_substr() for multibyte safety.
     * This is a fallback strategy that provides guaranteed compliance with character
     * limits but may break words or sentences at awkward positions.
     *
     * @param string $text The text to be chunked
     * @param int $limit The maximum character length per chunk (from provider)
     *
     * @return array<int, string> Array of text chunks, each within the limit
     *
     * @example
     * $strategy = new CharacterChunkingStrategy();
     * $chunks = $strategy->chunk('This is a long text...', 10);
     * // Returns: ['This is a ', 'long text.', '..']
     */
    public function chunk(string $text, int $limit): array
    {
        if (mb_strlen($text) <= $limit) {
            return [$text];
        }

        $chunks = [];
        $offset = 0;
        $length = mb_strlen($text);

        while ($offset < $length) {
            $chunk = mb_substr($text, $offset, $limit);
            $chunks[] = $chunk;
            $offset += $limit;
        }

        return $chunks;
    }
}
