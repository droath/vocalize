<?php

declare(strict_types=1);

use Droath\Vocalize\Enums\Provider;
use Droath\Vocalize\Facades\Vocalize;
use Droath\Vocalize\Contracts\Response;
use Illuminate\Support\Facades\Storage;
use Droath\Vocalize\Contracts\HttpClient;
use Droath\Vocalize\Services\TextToSpeechService;

describe('Facade API Integration', function () {
    beforeEach(function () {
        Config::set('vocalize.storage.disk', 'local');
        Storage::fake('local');

        // Mock HTTP client for provider API calls
        $this->mockHttpClient = Mockery::mock(HttpClient::class);
        app()->instance(HttpClient::class, $this->mockHttpClient);
    });

    afterEach(function () {
        Mockery::close();
    });

    test('facade provides clean API for synchronous synthesis', function () {
        // Arrange: Mock provider response
        $mockResponse = Mockery::mock(Response::class);
        $mockResponse->shouldReceive('isSuccessful')->andReturn(true);
        $mockResponse->shouldReceive('getStatusCode')->andReturn(200);
        $mockResponse->shouldReceive('getBody')->andReturn('audio-data');

        $this->mockHttpClient
            ->shouldReceive('post')
            ->once()
            ->andReturn($mockResponse);

        // Act: Use facade for synthesis
        $result = Vocalize::synthesize('Hello world');

        // Assert: Returns single file path (string, not array for single chunk)
        expect($result)->toBeString();
        expect(Storage::disk('local')->exists($result))->toBeTrue();
    });

    test('facade checkQuota method integrates with QuotaService', function () {
        // Create some existing files to simulate usage (use tts/{userId}/ structure)
        Storage::disk('local')->put('tts/1/2024-01-01/file1.mp3', str_repeat('x', 1000));
        Storage::disk('local')->put('tts/1/2024-01-01/file2.mp3', str_repeat('x', 2000));

        // This should not throw exception as we're under quota
        expect(fn () => Vocalize::provider(Provider::DEEPGRAM)->checkQuota(1, 1000))
            ->not->toThrow(Exception::class);
    });

    test('facade can create service with explicit provider', function () {
        // Facade requires explicit provider, no default service
        $service = Vocalize::provider(Provider::DEEPGRAM);

        expect($service)->toBeInstanceOf(TextToSpeechService::class);
    });

    test('facade voices method returns cached voice list', function () {
        // Arrange: Mock voice list response
        $mockResponse = Mockery::mock(Response::class);
        $mockResponse->shouldReceive('isSuccessful')->andReturn(true);
        $mockResponse->shouldReceive('getStatusCode')->andReturn(200);
        $mockResponse->shouldReceive('getBody')->andReturn(json_encode([
            'voices' => [
                ['name' => 'aura-asteria-en'],
                ['name' => 'aura-luna-en'],
            ],
        ]));

        $this->mockHttpClient
            ->shouldReceive('get')
            ->once()
            ->andReturn($mockResponse);

        // Act: Get voices via facade with explicit provider
        $voices = Vocalize::provider(Provider::DEEPGRAM)->voices();

        // Assert: Returns array of voices
        expect($voices)->toBeArray();
    });

    test('facade queue method accepts context', function () {
        // Mock Queue to verify job is dispatched with context
        Queue::fake();

        // Act: Use facade to queue with context and explicit provider
        Vocalize::provider(Provider::DEEPGRAM)->queue(['user_id' => 1, 'tenant_id' => 5])->synthesize('Test text');

        // Assert: Job was queued with context
        Queue::assertPushed(Droath\Vocalize\Jobs\SynthesizeTextJob::class, function ($job) {
            return $job->context['user_id'] === 1
                && $job->context['tenant_id'] === 5;
        });
    });
})->group('integration', 'facade');
