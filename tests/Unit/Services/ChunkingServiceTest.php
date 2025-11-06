<?php

declare(strict_types=1);

use Droath\Vocalize\Services\ChunkingService;
use Droath\Vocalize\Contracts\ChunkingStrategy;

beforeEach(function () {
    // Create mock strategies for testing
    $this->sentenceStrategy = Mockery::mock(ChunkingStrategy::class);
    $this->markdownStrategy = Mockery::mock(ChunkingStrategy::class);
    $this->tokenStrategy = Mockery::mock(ChunkingStrategy::class);
    $this->characterStrategy = Mockery::mock(ChunkingStrategy::class);

    $this->strategies = [
        'sentence' => $this->sentenceStrategy,
        'markdown' => $this->markdownStrategy,
        'token' => $this->tokenStrategy,
        'character' => $this->characterStrategy,
    ];
});

test('chunking service selects sentence strategy from config', function () {
    config(['vocalize.chunking_strategy' => 'sentence']);

    $this->sentenceStrategy->shouldReceive('chunk')
        ->once()
        ->with('Test text', 100)
        ->andReturn(['Test text']);

    $service = new ChunkingService($this->strategies);
    $chunks = $service->chunkText('Test text', 100);

    expect($chunks)->toBe(['Test text']);
});

test('chunking service selects markdown strategy from config', function () {
    config(['vocalize.chunking_strategy' => 'markdown']);

    $this->markdownStrategy->shouldReceive('chunk')
        ->once()
        ->with('# Markdown text', 100)
        ->andReturn(['# Markdown text']);

    $service = new ChunkingService($this->strategies);
    $chunks = $service->chunkText('# Markdown text', 100);

    expect($chunks)->toBe(['# Markdown text']);
});

test('chunking service validates chunks do not exceed provider limit', function () {
    config(['vocalize.chunking_strategy' => 'sentence']);

    $this->sentenceStrategy->shouldReceive('chunk')
        ->once()
        ->with('Short text', 100)
        ->andReturn(['Short text', 'Another chunk']);

    $service = new ChunkingService($this->strategies);
    $chunks = $service->chunkText('Short text', 100);

    expect($chunks)->toHaveCount(2)
        ->and(mb_strlen($chunks[0]))->toBeLessThanOrEqual(100)
        ->and(mb_strlen($chunks[1]))->toBeLessThanOrEqual(100);
});

test('chunking service orchestrates text splitting with token strategy', function () {
    config(['vocalize.chunking_strategy' => 'token']);

    $longText = str_repeat('word ', 50);

    $this->tokenStrategy->shouldReceive('chunk')
        ->once()
        ->with($longText, 100)
        ->andReturn(['chunk1', 'chunk2', 'chunk3']);

    $service = new ChunkingService($this->strategies);
    $chunks = $service->chunkText($longText, 100);

    expect($chunks)->toHaveCount(3);
});
