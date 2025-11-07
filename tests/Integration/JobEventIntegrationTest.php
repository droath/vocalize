<?php

declare(strict_types=1);

use Droath\Vocalize\Enums\Provider;
use Droath\Vocalize\Facades\Vocalize;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Droath\Vocalize\Contracts\Response;
use Illuminate\Support\Facades\Storage;
use Droath\Vocalize\Contracts\HttpClient;
use Droath\Vocalize\Events\SynthesisFailed;
use Droath\Vocalize\Events\TextSynthesized;
use Droath\Vocalize\Jobs\SynthesizeTextJob;
use Droath\Vocalize\Exceptions\ProviderException;
use Droath\Vocalize\Services\TextToSpeechService;

describe('Job and Event Integration', function () {
    beforeEach(function () {
        Config::set('vocalize.storage.disk', 'local');
        Storage::fake('local');
        Event::fake();
        Queue::fake();

        // Mock HTTP client
        $this->mockHttpClient = Mockery::mock(HttpClient::class);
        app()->instance(HttpClient::class, $this->mockHttpClient);
    });

    afterEach(function () {
        Mockery::close();
    });

    test('queued synthesis dispatches job with correct parameters', function () {
        // Act: Queue synthesis via facade with context and explicit provider
        Vocalize::provider(Provider::DEEPGRAM)->queue(['user_id' => 1])->synthesize('Hello world', ['voice' => 'test']);

        // Assert: Job was dispatched with correct data
        Queue::assertPushed(SynthesizeTextJob::class, function ($job) {
            return $job->context === ['user_id' => 1]
                && $job->text === 'Hello world'
                && $job->options === ['voice' => 'test'];
            // Note: provider is private readonly, cannot be accessed in assertions
        });
    });

    test('successful job execution dispatches TextSynthesized event', function () {
        // Arrange: Mock provider response
        $mockResponse = Mockery::mock(Response::class);
        $mockResponse->shouldReceive('isSuccessful')->andReturn(true);
        $mockResponse->shouldReceive('getStatusCode')->andReturn(200);
        $mockResponse->shouldReceive('getBody')->andReturn('audio-data');

        $this->mockHttpClient
            ->shouldReceive('post')
            ->once()
            ->andReturn($mockResponse);

        // Don't fake events - we want them to actually fire
        Event::fake([TextSynthesized::class]);

        // Act: Execute job directly with Provider enum
        $context = ['user_id' => 1];
        $job = new SynthesizeTextJob('Test text', ['voice' => 'test'], $context, Provider::DEEPGRAM);
        // Resolve service from container (which auto-wires all dependencies)
        $service = app(TextToSpeechService::class);
        $service->provider(Provider::DEEPGRAM);
        $job->handle($service);

        // Assert: TextSynthesized event was dispatched with Provider enum
        Event::assertDispatched(TextSynthesized::class, function ($event) use ($context) {
            return $event->context === $context
                && is_array($event->fileUrls)
                && count($event->fileUrls) > 0
                && $event->provider === Provider::DEEPGRAM
                && $event->options === ['voice' => 'test']
                && $event->totalSize > 0
                && $event->processingTime > 0;
        });
    });

    test('failed job execution dispatches SynthesisFailed event', function () {
        // Arrange: Mock provider to throw exception
        $this->mockHttpClient
            ->shouldReceive('post')
            ->once()
            ->andThrow(new ProviderException('API error', 'deepgram'));

        // Don't fake events - we want them to actually fire
        Event::fake([SynthesisFailed::class]);

        // Act: Execute job that will fail with Provider enum
        $context = ['user_id' => 1];
        $job = new SynthesizeTextJob('Test text', [], $context, Provider::DEEPGRAM);
        // Resolve service from container (which auto-wires all dependencies)
        $service = app(TextToSpeechService::class);
        $service->provider(Provider::DEEPGRAM);

        try {
            $job->handle($service);
        } catch (Exception $e) {
            // Job should handle this internally
        }

        // Assert: SynthesisFailed event was dispatched with Provider enum
        Event::assertDispatched(SynthesisFailed::class, function ($event) use ($context) {
            return $event->context === $context
                && $event->text === 'Test text'
                && $event->provider === Provider::DEEPGRAM
                && str_contains($event->error, 'API error');
        });
    });

    test('multi-chunk synthesis dispatches single event with all file URLs', function () {
        // Arrange: Mock responses for multiple chunks
        $mockResponse1 = Mockery::mock(Response::class);
        $mockResponse1->shouldReceive('isSuccessful')->andReturn(true);
        $mockResponse1->shouldReceive('getStatusCode')->andReturn(200);
        $mockResponse1->shouldReceive('getBody')->andReturn('chunk-1-data');

        $mockResponse2 = Mockery::mock(Response::class);
        $mockResponse2->shouldReceive('isSuccessful')->andReturn(true);
        $mockResponse2->shouldReceive('getStatusCode')->andReturn(200);
        $mockResponse2->shouldReceive('getBody')->andReturn('chunk-2-data');

        $this->mockHttpClient
            ->shouldReceive('post')
            ->twice()
            ->andReturn($mockResponse1, $mockResponse2);

        Event::fake([TextSynthesized::class]);

        // Act: Synthesize long text that will be chunked with Provider enum
        $longText = str_repeat('This is a sentence. ', 200); // ~4000 chars
        $context = ['user_id' => 1];
        $job = new SynthesizeTextJob($longText, [], $context, Provider::DEEPGRAM);
        // Resolve service from container (which auto-wires all dependencies)
        $service = app(TextToSpeechService::class);
        $service->provider(Provider::DEEPGRAM);
        $job->handle($service);

        // Assert: Single event with multiple file URLs
        Event::assertDispatched(TextSynthesized::class, function ($event) {
            return count($event->fileUrls) === 2; // Two chunks
        });
    });

    test('context passes through job to event on success', function () {
        // Arrange
        $context = [
            'user_id' => 1,
            'tenant_id' => 5,
            'request_id' => 'abc-123',
            'feature_flag' => 'premium',
        ];

        $mockResponse = Mockery::mock(Response::class);
        $mockResponse->shouldReceive('isSuccessful')->andReturn(true);
        $mockResponse->shouldReceive('getStatusCode')->andReturn(200);
        $mockResponse->shouldReceive('getBody')->andReturn('audio-data');

        $this->mockHttpClient
            ->shouldReceive('post')
            ->once()
            ->andReturn($mockResponse);

        Event::fake([TextSynthesized::class]);

        // Act: Create job with Provider enum
        $job = new SynthesizeTextJob('Test', [], $context, Provider::DEEPGRAM);
        // Resolve service from container (which auto-wires all dependencies)
        $service = app(TextToSpeechService::class);
        $service->provider(Provider::DEEPGRAM);
        $job->handle($service);

        // Assert: All context fields are preserved
        Event::assertDispatched(TextSynthesized::class, function ($event) use ($context) {
            return $event->context === $context
                && $event->context['user_id'] === 1
                && $event->context['tenant_id'] === 5
                && $event->context['request_id'] === 'abc-123'
                && $event->context['feature_flag'] === 'premium';
        });
    });

    test('context passes through job to event on failure', function () {
        // Arrange
        $context = [
            'user_id' => 42,
            'organization_id' => 10,
        ];

        $this->mockHttpClient
            ->shouldReceive('post')
            ->once()
            ->andThrow(new ProviderException('API error', 'deepgram'));

        Event::fake([SynthesisFailed::class]);

        // Act: Create job with Provider enum
        $job = new SynthesizeTextJob('Test', [], $context, Provider::DEEPGRAM);
        // Resolve service from container (which auto-wires all dependencies)
        $service = app(TextToSpeechService::class);
        $service->provider(Provider::DEEPGRAM);

        try {
            $job->handle($service);
        } catch (Exception $e) {
            // Expected
        }

        // Assert: All context fields are preserved
        Event::assertDispatched(SynthesisFailed::class, function ($event) use ($context) {
            return $event->context === $context
                && $event->context['user_id'] === 42
                && $event->context['organization_id'] === 10;
        });
    });
})->group('integration', 'jobs', 'events');
