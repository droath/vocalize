<?php

declare(strict_types=1);

namespace Droath\Vocalize\Contracts;

/**
 * Chunking Strategy Contract
 *
 * Defines the interface for text chunking strategies that split long texts
 * into smaller chunks that comply with provider character limits. Each strategy
 * implements a different approach to chunking (sentence-based, markdown-aware,
 * token-based, or character-based).
 *
 * This follows the Strategy Pattern, allowing runtime selection of different
 * chunking algorithms based on configuration or content type.
 */
interface ChunkingStrategy
{
    /**
     * Split text into chunks that do not exceed the specified character limit
     *
     * Each strategy implements its own approach to splitting:
     * - Sentence-based: Split at sentence boundaries (. ! ?)
     * - Markdown: Preserve markdown structure (code blocks, links)
     * - Token-based: Split at token boundaries using tiktoken
     * - Character: Simple substring splitting as fallback
     *
     * @param string $text The text to be chunked
     * @param int $limit The maximum character length per chunk
     *
     * @return array<int, string> Array of text chunks, each within the limit
     *
     * @example
     * // Sentence-based chunking
     * $strategy = new SentenceChunkingStrategy();
     * $chunks = $strategy->chunk('First sentence. Second sentence.', 20);
     * // Returns: ['First sentence.', 'Second sentence.']
     * @example
     * // Markdown-aware chunking
     * $strategy = new MarkdownChunkingStrategy();
     * $text = '# Title\n\nParagraph with `code`.';
     * $chunks = $strategy->chunk($text, 50);
     * // Preserves markdown structure across chunks
     */
    public function chunk(string $text, int $limit): array;
}
