<?php

declare(strict_types=1);

use Droath\Vocalize\Enums\Provider;
use Droath\Vocalize\Facades\Vocalize;
use Droath\Vocalize\Contracts\Response;
use Illuminate\Support\Facades\Storage;
use Droath\Vocalize\Contracts\HttpClient;
use Droath\Vocalize\Exceptions\StorageQuotaExceededException;

describe('Quota Enforcement Integration', function () {
    beforeEach(function () {
        Config::set('vocalize.storage.disk', 'local');
        Storage::fake('local');

        // Set a low quota for testing (1MB)
        config(['vocalize.storage.quota_mb' => 1]);

        // Mock HTTP client
        $this->mockHttpClient = Mockery::mock(HttpClient::class);
        app()->instance(HttpClient::class, $this->mockHttpClient);
    });

    afterEach(function () {
        Mockery::close();
    });

    test('quota checking is now manual and must be called explicitly', function () {
        // Arrange: Create files to exceed quota
        $largeContent = str_repeat('x', 900 * 1024); // 900KB
        Storage::disk('local')->put('tts/1/2024-01-01/large1.mp3', $largeContent);
        Storage::disk('local')->put('tts/1/2024-01-01/large2.mp3', $largeContent);
        // Total: ~1.8MB, exceeds 1MB quota

        // Mock response - synthesis would succeed if we don't check quota
        $mockResponse = Mockery::mock(Response::class);
        $mockResponse->shouldReceive('isSuccessful')->andReturn(true);
        $mockResponse->shouldReceive('getStatusCode')->andReturn(200);
        $mockResponse->shouldReceive('getBody')->andReturn('audio-data');

        // Without explicit quota check, synthesis should succeed (no automatic quota check)
        $this->mockHttpClient
            ->shouldReceive('post')
            ->once()
            ->andReturn($mockResponse);

        // Act: Synthesize without checking quota first
        $result = Vocalize::provider(Provider::DEEPGRAM)->synthesize('This will succeed without quota check');

        // Assert: Synthesis succeeded (quota not checked automatically)
        expect($result)->toBeString();
    });

    test('quota check throws exception when explicitly called and exceeded', function () {
        // Arrange: Create files to exceed quota
        $largeContent = str_repeat('x', 900 * 1024); // 900KB
        Storage::disk('local')->put('tts/1/2024-01-01/large1.mp3', $largeContent);
        Storage::disk('local')->put('tts/1/2024-01-01/large2.mp3', $largeContent);
        // Total: ~1.8MB, exceeds 1MB quota

        // Act & Assert: Explicit quota check should throw exception
        expect(fn () => Vocalize::provider(Provider::DEEPGRAM)->checkQuota(1, 50000))
            ->toThrow(StorageQuotaExceededException::class);
    });

    test('allows synthesis when under quota after explicit check', function () {
        // Arrange: Create small files under quota
        $smallContent = str_repeat('x', 100 * 1024); // 100KB
        Storage::disk('local')->put('tts/1/2024-01-01/small.mp3', $smallContent);
        // Total: 100KB, well under 1MB quota

        // Explicit quota check should pass
        Vocalize::provider(Provider::DEEPGRAM)->checkQuota(1, 50000);

        // Mock provider response
        $mockResponse = Mockery::mock(Response::class);
        $mockResponse->shouldReceive('isSuccessful')->andReturn(true);
        $mockResponse->shouldReceive('getStatusCode')->andReturn(200);
        $mockResponse->shouldReceive('getBody')->andReturn('new-audio-data');

        $this->mockHttpClient
            ->shouldReceive('post')
            ->once()
            ->andReturn($mockResponse);

        // Act: Synthesis should succeed
        $result = Vocalize::provider(Provider::DEEPGRAM)->synthesize('This should succeed');

        // Assert: File was created (single chunk returns string)
        expect($result)->toBeString();
        expect(Storage::disk('local')->exists($result))->toBeTrue();
    });

    test('quota is calculated per user separately', function () {
        // Arrange: User 1 has files near quota
        $largeContent = str_repeat('x', 900 * 1024); // 900KB
        Storage::disk('local')->put('tts/1/2024-01-01/large.mp3', $largeContent);

        // User 1 quota check should pass (900KB < 1MB)
        expect(fn () => Vocalize::provider(Provider::DEEPGRAM)->checkQuota(1, 50000))
            ->not->toThrow(StorageQuotaExceededException::class);

        // User 2 has no files, quota check should definitely pass
        expect(fn () => Vocalize::provider(Provider::DEEPGRAM)->checkQuota(2, 50000))
            ->not->toThrow(StorageQuotaExceededException::class);
    });

    test('checkQuota method throws exception with usage details', function () {
        // Arrange: Create files to exceed quota
        $largeContent = str_repeat('x', 500 * 1024); // 500KB each
        Storage::disk('local')->put('tts/1/2024-01-01/file1.mp3', $largeContent);
        Storage::disk('local')->put('tts/1/2024-01-01/file2.mp3', $largeContent);
        Storage::disk('local')->put('tts/1/2024-01-01/file3.mp3', $largeContent);
        // Total: 1.5MB, exceeds 1MB quota

        try {
            // Act: Check quota
            Vocalize::provider(Provider::DEEPGRAM)->checkQuota(1, 1000);
            $this->fail('Expected StorageQuotaExceededException to be thrown');
        } catch (StorageQuotaExceededException $e) {
            // Assert: Exception contains usage information
            expect($e->getUserId())->toBe(1);
            expect($e->getCurrentUsage())->toBeGreaterThan(1 * 1024 * 1024); // Over 1MB
            expect($e->getQuotaLimit())->toBe(1 * 1024 * 1024); // 1MB limit
        }
    });

    test('developers must remember to check quota before synthesis if needed', function () {
        // This test demonstrates the new pattern where quota checking is explicit

        // Arrange: User has some existing usage
        $content = str_repeat('x', 500 * 1024); // 500KB
        Storage::disk('local')->put('tts/1/2024-01-01/existing.mp3', $content);

        // Mock synthesis response
        $mockResponse = Mockery::mock(Response::class);
        $mockResponse->shouldReceive('isSuccessful')->andReturn(true);
        $mockResponse->shouldReceive('getStatusCode')->andReturn(200);
        $mockResponse->shouldReceive('getBody')->andReturn('audio-data');

        $this->mockHttpClient
            ->shouldReceive('post')
            ->once()
            ->andReturn($mockResponse);

        // Act: Best practice - check quota before synthesis
        $userId = 1;
        $estimatedSize = 100 * 1024; // 100KB

        try {
            Vocalize::provider(Provider::DEEPGRAM)->checkQuota($userId, $estimatedSize);
            $quotaCheckPassed = true;
        } catch (StorageQuotaExceededException $e) {
            $quotaCheckPassed = false;
        }

        // Only synthesize if quota check passed
        if ($quotaCheckPassed) {
            $result = Vocalize::provider(Provider::DEEPGRAM)->synthesize('Some text');
            expect($result)->toBeString();
        }

        // Assert: This pattern gives developers explicit control
        expect($quotaCheckPassed)->toBeTrue();
    });
})->group('integration', 'quota');
