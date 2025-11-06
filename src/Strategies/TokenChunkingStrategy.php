<?php

declare(strict_types=1);

namespace Droath\Vocalize\Strategies;

use Exception;
use Yethee\Tiktoken\EncoderProvider;
use Droath\Vocalize\Contracts\ChunkingStrategy;

/**
 * Token-Based Chunking Strategy
 *
 * Uses tiktoken-php library for precise token counting and splitting. This provides
 * more accurate control over API limits compared to character-based chunking, as many
 * APIs charge based on tokens rather than characters.
 *
 * Integrates the yethee/tiktoken-php package to count tokens and ensure chunks
 * stay within configured token limits while also respecting character limits.
 */
class TokenChunkingStrategy implements ChunkingStrategy
{
    /**
     * Split text into chunks based on token boundaries
     *
     * Uses tiktoken to count tokens and ensures chunks don't exceed the configured
     * token limit. Falls back to character limit if token counting fails. This is
     * more accurate for API limits that use token-based pricing.
     *
     * @param string $text The text to be chunked
     * @param int $limit The maximum character length per chunk (from provider)
     *
     * @return array<int, string> Array of text chunks, each within the limit
     *
     * @example
     * $strategy = new TokenChunkingStrategy();
     * $chunks = $strategy->chunk('Long text content...', 1000);
     * // Returns chunks based on token boundaries
     */
    public function chunk(string $text, int $limit): array
    {
        if (mb_strlen($text) <= $limit) {
            return [$text];
        }

        try {
            $provider = new EncoderProvider();
            $encoder = $provider->getForModel('gpt-4');

            $tokenLimit = config('vocalize.token_limit', 1000);

            $words = preg_split('/\s+/', $text);
            $chunks = [];
            $currentChunk = '';
            $currentTokens = 0;

            foreach ($words as $word) {
                $wordTokens = count($encoder->encode($word.' '));

                if ($currentChunk !== '' &&
                    ($currentTokens + $wordTokens > $tokenLimit ||
                     mb_strlen($currentChunk.' '.$word) > $limit)) {
                    $chunks[] = trim($currentChunk);
                    $currentChunk = $word;
                    $currentTokens = count($encoder->encode($word));
                } else {
                    $currentChunk = $currentChunk === '' ? $word : $currentChunk.' '.$word;
                    $currentTokens += $wordTokens;
                }
            }

            if ($currentChunk !== '') {
                $chunks[] = trim($currentChunk);
            }

            return empty($chunks) ? [$text] : $chunks;

        } catch (Exception $e) {
            return $this->fallbackChunk($text, $limit);
        }
    }

    /**
     * Fallback to simple character chunking if token counting fails
     *
     * @param string $text The text to be chunked
     * @param int $limit The maximum character length per chunk
     *
     * @return array<int, string> Array of text chunks
     */
    private function fallbackChunk(string $text, int $limit): array
    {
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
