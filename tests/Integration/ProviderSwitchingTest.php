<?php

declare(strict_types=1);

use Droath\Vocalize\Enums\Provider;
use Droath\Vocalize\Facades\Vocalize;
use Droath\Vocalize\Contracts\Response;
use Illuminate\Support\Facades\Storage;
use Droath\Vocalize\Contracts\HttpClient;

describe('Provider Switching Integration', function () {
    beforeEach(function () {
        Config::set('vocalize.storage.disk', 'local');
        Storage::fake('local');

        // Mock HTTP client
        $this->mockHttpClient = Mockery::mock(HttpClient::class);
        app()->instance(HttpClient::class, $this->mockHttpClient);
    });

    afterEach(function () {
        Mockery::close();
    });

    test('explicit provider synthesis works end-to-end', function () {
        // Arrange: Mock response for Deepgram
        $mockResponse = Mockery::mock(Response::class);
        $mockResponse->shouldReceive('isSuccessful')->andReturn(true);
        $mockResponse->shouldReceive('getStatusCode')->andReturn(200);
        $mockResponse->shouldReceive('getBody')->andReturn('audio-data');

        $this->mockHttpClient
            ->shouldReceive('post')
            ->once()
            ->andReturn($mockResponse);

        // Act: Synthesis with explicit provider
        $result = Vocalize::provider(Provider::DEEPGRAM)->synthesize('Hello from Deepgram');

        // Assert: Synthesis succeeded (single chunk returns string)
        expect($result)->toBeString();
        expect(Storage::disk('local')->exists($result))->toBeTrue();
    });

    test('provider respects character limits for chunking', function () {
        // Arrange: Mock responses for multiple chunks
        $mockResponse = Mockery::mock(Response::class);
        $mockResponse->shouldReceive('isSuccessful')->andReturn(true);
        $mockResponse->shouldReceive('getStatusCode')->andReturn(200);
        $mockResponse->shouldReceive('getBody')->andReturn('audio-data');

        // Deepgram has 2000 char limit
        $textUnder2000 = str_repeat('x', 1500);
        $textOver2000 = str_repeat('This is sentence. ', 200); // ~3600 chars

        // For text under limit: single chunk
        $this->mockHttpClient
            ->shouldReceive('post')
            ->once()
            ->andReturn($mockResponse);

        $result1 = Vocalize::provider(Provider::DEEPGRAM)->synthesize($textUnder2000);
        expect($result1)->toBeString(); // Single chunk

        // For text over limit: multiple chunks
        $mockResponse2 = Mockery::mock(Response::class);
        $mockResponse2->shouldReceive('isSuccessful')->andReturn(true);
        $mockResponse2->shouldReceive('getStatusCode')->andReturn(200);
        $mockResponse2->shouldReceive('getBody')->andReturn('audio-data-2');

        $this->mockHttpClient
            ->shouldReceive('post')
            ->twice()
            ->andReturn($mockResponse, $mockResponse2);

        $result2 = Vocalize::provider(Provider::DEEPGRAM)->synthesize($textOver2000);
        expect($result2)->toBeArray(); // Multiple chunks
        expect(count($result2))->toBeGreaterThan(1);
    });

    test('voice list caching works with correct cache key', function () {
        // Arrange: Mock voice list response
        $mockResponse = Mockery::mock(Response::class);
        $mockResponse->shouldReceive('isSuccessful')->andReturn(true);
        $mockResponse->shouldReceive('getStatusCode')->andReturn(200);
        $mockResponse->shouldReceive('getBody')->andReturn(json_encode([
            'voices' => [['name' => 'test-voice']],
        ]));

        $this->mockHttpClient
            ->shouldReceive('get')
            ->once() // Should only call API once due to caching
            ->andReturn($mockResponse);

        // Act: Get voices multiple times with explicit provider
        $voices1 = Vocalize::provider(Provider::DEEPGRAM)->voices();
        $voices2 = Vocalize::provider(Provider::DEEPGRAM)->voices();

        // Assert: Both calls succeeded and returned same data
        expect($voices1)->toBeArray();
        expect($voices2)->toBe($voices1);

        // Verify cache key
        expect(Cache::has('vocalize.voices.deepgram'))->toBeTrue();
    });
})->group('integration', 'providers');
