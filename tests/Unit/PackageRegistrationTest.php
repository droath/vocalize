<?php

declare(strict_types=1);

use Droath\Vocalize\Services\TextToSpeechService;

test('config file publishes correctly', function () {
    $configPath = config_path('vocalize.php');

    // Check if config can be accessed
    expect(config('vocalize'))->toBeArray()
        ->and(config('vocalize.default'))->toBe('deepgram')
        ->and(config('vocalize.providers'))->toBeArray()
        ->and(config('vocalize.providers.deepgram'))->toBeArray()
        ->and(config('vocalize.providers.google'))->toBeArray();
});

test('service provider registers required bindings', function () {
    // Only HttpClient, ChunkingService, and QuotaService should be bound
    // TextToSpeechService is NOT auto-bound, must be created explicitly with a provider
    expect(app()->bound(Droath\Vocalize\Contracts\HttpClient::class))->toBeTrue()
        ->and(app()->bound(Droath\Vocalize\Services\ChunkingService::class))->toBeTrue()
        ->and(app()->bound(Droath\Vocalize\Services\QuotaService::class))->toBeTrue();
});

test('config has all required keys', function () {
    expect(config('vocalize'))->toHaveKeys([
        'default',
        'providers',
        'chunking_strategy',
        'token_limit',
        'storage',
        'cache',
        'queue',
        'user_model',
    ]);
});
