<?php

declare(strict_types=1);

namespace Droath\Vocalize\Services;

use RuntimeException;
use InvalidArgumentException;
use Droath\Vocalize\Contracts\ChunkingStrategy;

/**
 * Chunking Service
 *
 * Orchestrates text chunking by selecting and delegating to the appropriate
 * chunking strategy based on configuration. Validates that all chunks comply
 * with provider character limits.
 *
 * This service acts as a context in the Strategy Pattern, managing strategy
 * selection and ensuring consistent chunk validation across all strategies.
 */
class ChunkingService
{
    /**
     * Create a new ChunkingService instance
     *
     * @param array<string, ChunkingStrategy> $strategies Map of strategy names to implementations
     */
    public function __construct(
        private readonly array $strategies
    ) {}

    /**
     * Chunk text using the configured strategy
     *
     * Selects the appropriate chunking strategy based on the configuration,
     * delegates the chunking operation, and validates that all chunks
     * comply with the provider's character limit.
     *
     * @param string $text The text to be chunked
     * @param int $limit The maximum character length per chunk (from provider)
     *
     * @return array<int, string> Array of text chunks, each within the limit
     *
     * @throws InvalidArgumentException If the configured strategy is not found
     *
     * @example
     * $service = new ChunkingService($strategies);
     * $chunks = $service->chunkText('Long text...', 2000);
     * // Returns: ['chunk1', 'chunk2', ...]
     */
    public function chunkText(string $text, int $limit): array
    {
        $strategyName = config('vocalize.chunking_strategy', 'sentence');

        if (! isset($this->strategies[$strategyName])) {
            throw new InvalidArgumentException(
                "Unknown chunking strategy: {$strategyName}. Available strategies: ".
                implode(', ', array_keys($this->strategies))
            );
        }

        $strategy = $this->strategies[$strategyName];
        $chunks = $strategy->chunk($text, $limit);

        $this->validateChunks($chunks, $limit);

        return $chunks;
    }

    /**
     * Validate that all chunks are within the character limit
     *
     * @param array<int, string> $chunks The chunks to validate
     * @param int $limit The maximum character length per chunk
     *
     * @throws RuntimeException If any chunk exceeds the limit
     */
    private function validateChunks(array $chunks, int $limit): void
    {
        foreach ($chunks as $index => $chunk) {
            $length = mb_strlen($chunk);

            if ($length > $limit) {
                throw new RuntimeException(
                    "Chunk {$index} exceeds character limit. ".
                    "Length: {$length}, Limit: {$limit}"
                );
            }
        }
    }
}
