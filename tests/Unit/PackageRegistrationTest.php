<?php

declare(strict_types=1);

use Droath\Vocalize\Facades\Vocalize;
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

test('service provider registers bindings', function () {
    expect(app()->bound(TextToSpeechService::class))->toBeTrue()
        ->and(app(TextToSpeechService::class))->toBeInstanceOf(TextToSpeechService::class);
});

test('facade accessor returns correct service', function () {
    $service = Vocalize::getFacadeRoot();

    expect($service)->toBeInstanceOf(TextToSpeechService::class);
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
