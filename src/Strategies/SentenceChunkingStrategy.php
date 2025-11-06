<?php

declare(strict_types=1);

namespace Droath\Vocalize\Strategies;

use Droath\Vocalize\Contracts\ChunkingStrategy;

/**
 * Sentence-Based Chunking Strategy
 *
 * Splits text at sentence boundaries (periods, exclamation points, question marks)
 * while preserving punctuation. This is the most predictable strategy and works
 * well for general text content.
 *
 * Uses regex pattern `/(?<=[.!?])\s+/` to split after sentence-ending punctuation
 * followed by whitespace, ensuring natural sentence boundaries are respected.
 */
class SentenceChunkingStrategy implements ChunkingStrategy
{
    /**
     * Split text into chunks at sentence boundaries
     *
     * Splits text at periods, exclamation points, and question marks followed by
     * whitespace. Empty chunks are filtered out. Each chunk contains complete
     * sentences that fit within the character limit.
     *
     * @param string $text The text to be chunked
     * @param int $limit The maximum character length per chunk (from provider)
     *
     * @return array<int, string> Array of text chunks, each within the limit
     *
     * @example
     * $strategy = new SentenceChunkingStrategy();
     * $chunks = $strategy->chunk('First sentence. Second sentence.', 100);
     * // Returns: ['First sentence.', 'Second sentence.']
     */
    public function chunk(string $text, int $limit): array
    {
        $sentences = preg_split('/(?<=[.!?])\s+/', $text);

        $sentences = array_filter($sentences, fn ($sentence) => trim($sentence) !== '');

        $sentences = array_values($sentences);

        if (empty($sentences)) {
            return [$text];
        }

        $chunks = [];
        $currentChunk = '';

        foreach ($sentences as $sentence) {
            $sentence = trim($sentence);

            if (mb_strlen($sentence) > $limit) {
                if ($currentChunk !== '') {
                    $chunks[] = $currentChunk;
                    $currentChunk = '';
                }

                $offset = 0;
                $sentenceLength = mb_strlen($sentence);
                while ($offset < $sentenceLength) {
                    $chunks[] = mb_substr($sentence, $offset, $limit);
                    $offset += $limit;
                }

                continue;
            }

            if ($currentChunk !== '' && mb_strlen($currentChunk.' '.$sentence) > $limit) {
                $chunks[] = $currentChunk;
                $currentChunk = $sentence;
            } else {
                $currentChunk = $currentChunk === '' ? $sentence : $currentChunk.' '.$sentence;
            }
        }

        if ($currentChunk !== '') {
            $chunks[] = $currentChunk;
        }

        return empty($chunks) ? [$text] : array_values($chunks);
    }
}
