<?php

declare(strict_types=1);

use Droath\Vocalize\Strategies\TokenChunkingStrategy;
use Droath\Vocalize\Strategies\MarkdownChunkingStrategy;
use Droath\Vocalize\Strategies\SentenceChunkingStrategy;
use Droath\Vocalize\Strategies\CharacterChunkingStrategy;

describe('SentenceChunkingStrategy', function () {
    test('splits text at sentence boundaries with various punctuation', function () {
        $strategy = new SentenceChunkingStrategy();
        // Each sentence is about 20 chars, limit is 30 so max 1 sentence per chunk
        $text = 'First sentence here. Second sentence too! Third one here? Fourth sentence.';

        $chunks = $strategy->chunk($text, 30);

        expect($chunks)->toBeArray()
            ->and(count($chunks))->toBeGreaterThan(1);

        // Verify sentences are split properly
        $combined = implode(' ', $chunks);
        expect($combined)->toContain('First sentence here.')
            ->and($combined)->toContain('Second sentence too!')
            ->and($combined)->toContain('Third one here?')
            ->and($combined)->toContain('Fourth sentence.');
    });

    test('filters out empty chunks', function () {
        $strategy = new SentenceChunkingStrategy();
        $text = 'Sentence one.  Sentence two.   Sentence three.';

        $chunks = $strategy->chunk($text, 100);

        expect($chunks)->toBeArray()
            ->and($chunks)->not->toContain('');
    });

    test('handles text without punctuation', function () {
        $strategy = new SentenceChunkingStrategy();
        $text = 'This is text without any sentence boundaries';

        $chunks = $strategy->chunk($text, 100);

        expect($chunks)->toHaveCount(1)
            ->and($chunks[0])->toBe($text);
    });

    test('combines sentences within limit', function () {
        $strategy = new SentenceChunkingStrategy();
        $text = 'Hi. Bye.';

        $chunks = $strategy->chunk($text, 100);

        // Short sentences should be combined into one chunk
        expect($chunks)->toHaveCount(1)
            ->and($chunks[0])->toBe('Hi. Bye.');
    });
});

describe('MarkdownChunkingStrategy', function () {
    test('preserves code blocks during chunking', function () {
        $strategy = new MarkdownChunkingStrategy();
        $text = "# Title\n\nSome text with ```php\ncode block\n``` inside.";

        $chunks = $strategy->chunk($text, 100);

        // Should preserve the code block structure
        expect($chunks)->toBeArray()
            ->and(implode('', $chunks))->toContain('```php')
            ->and(implode('', $chunks))->toContain('code block')
            ->and(implode('', $chunks))->toContain('```');
    });

    test('preserves markdown links during chunking', function () {
        $strategy = new MarkdownChunkingStrategy();
        $text = 'Check out [Laravel](https://laravel.com) for more info.';

        $chunks = $strategy->chunk($text, 100);

        // Should preserve link structure
        expect(implode('', $chunks))->toContain('[Laravel](https://laravel.com)');
    });

    test('splits long markdown text into multiple chunks', function () {
        $strategy = new MarkdownChunkingStrategy();
        // Create text that will definitely exceed 200 chars
        $text = "# Heading\n\n".str_repeat('This is a long paragraph with lots of text. ', 20);

        $chunks = $strategy->chunk($text, 200);

        expect($chunks)->toBeArray()
            ->and(count($chunks))->toBeGreaterThan(1);

        // Each chunk should respect the general limit (allowing reasonable overhead for overlap)
        foreach ($chunks as $chunk) {
            // Allow up to 50% overhead for overlap and preserved elements
            expect(mb_strlen($chunk))->toBeLessThanOrEqual(300);
        }
    });

    test('handles short markdown text', function () {
        $strategy = new MarkdownChunkingStrategy();
        $text = "# Short Title\n\nShort paragraph.";

        $chunks = $strategy->chunk($text, 200);

        expect($chunks)->toHaveCount(1)
            ->and($chunks[0])->toBe($text);
    });
});

describe('TokenChunkingStrategy', function () {
    test('chunks text based on token limits', function () {
        $strategy = new TokenChunkingStrategy();
        $text = str_repeat('Hello world ', 100);

        $chunks = $strategy->chunk($text, 500);

        expect($chunks)->toBeArray()
            ->and(count($chunks))->toBeGreaterThan(0);

        // Each chunk should be within character limit
        foreach ($chunks as $chunk) {
            expect(mb_strlen($chunk))->toBeLessThanOrEqual(500);
        }
    });

    test('uses tiktoken for token counting', function () {
        $strategy = new TokenChunkingStrategy();
        $text = 'This is a test for token-based chunking.';

        $chunks = $strategy->chunk($text, 100);

        expect($chunks)->toBeArray()
            ->and($chunks)->not->toBeEmpty();
    });
});

describe('CharacterChunkingStrategy', function () {
    test('splits text at character boundaries as fallback', function () {
        $strategy = new CharacterChunkingStrategy();
        $text = str_repeat('a', 250);

        $chunks = $strategy->chunk($text, 100);

        expect($chunks)->toHaveCount(3)
            ->and(mb_strlen($chunks[0]))->toBe(100)
            ->and(mb_strlen($chunks[1]))->toBe(100)
            ->and(mb_strlen($chunks[2]))->toBe(50);
    });

    test('handles multibyte characters correctly', function () {
        $strategy = new CharacterChunkingStrategy();
        $text = '你好世界'.str_repeat('测试', 50); // Chinese characters

        $chunks = $strategy->chunk($text, 50);

        expect($chunks)->toBeArray();

        // Each chunk should be within the limit (multibyte safe)
        foreach ($chunks as $chunk) {
            expect(mb_strlen($chunk))->toBeLessThanOrEqual(50);
        }
    });

    test('returns single chunk when text is shorter than limit', function () {
        $strategy = new CharacterChunkingStrategy();
        $text = 'Short text';

        $chunks = $strategy->chunk($text, 100);

        expect($chunks)->toHaveCount(1)
            ->and($chunks[0])->toBe($text);
    });
});
