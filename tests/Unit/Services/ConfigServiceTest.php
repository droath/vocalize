<?php

declare(strict_types=1);

use Droath\Vocalize\Enums\Provider;
use Droath\Vocalize\Services\ConfigService;

describe('ConfigService', function () {
    test('getDefaultProvider returns Provider enum from config', function () {
        config(['vocalize.default' => 'deepgram']);

        $configService = new ConfigService();
        $provider = $configService->getDefaultProvider();

        expect($provider)
            ->toBeInstanceOf(Provider::class)
            ->toBe(Provider::DEEPGRAM);
    });

    test('getDefaultProvider handles google provider', function () {
        config(['vocalize.default' => 'google']);

        $configService = new ConfigService();
        $provider = $configService->getDefaultProvider();

        expect($provider)
            ->toBeInstanceOf(Provider::class)
            ->toBe(Provider::GOOGLE);
    });

    test('getChunkingStrategy returns configured strategy', function () {
        config(['vocalize.chunking_strategy' => 'sentence']);

        $configService = new ConfigService();

        expect($configService->getChunkingStrategy())->toBe('sentence');
    });

    test('getStorageDisk returns configured disk', function () {
        config(['vocalize.storage.disk' => 'local']);

        $configService = new ConfigService();

        expect($configService->getStorageDisk())->toBe('local');
    });

    test('getStoragePath returns configured path', function () {
        config(['vocalize.storage.path' => 'tts']);

        $configService = new ConfigService();

        expect($configService->getStoragePath())->toBe('tts');
    });

    test('getStorageQuotaMb returns configured quota', function () {
        config(['vocalize.storage.quota_mb' => 1000]);

        $configService = new ConfigService();

        expect($configService->getStorageQuotaMb())->toBe(1000);
    });

    test('getQueueName returns configured queue', function () {
        config(['vocalize.queue' => 'default']);

        $configService = new ConfigService();

        expect($configService->getQueueName())->toBe('default');
    });

    test('getVoiceListCacheTtl returns configured TTL', function () {
        config(['vocalize.cache.voice_list_ttl' => 10080]);

        $configService = new ConfigService();

        expect($configService->getVoiceListCacheTtl())->toBe(10080);
    });
});
