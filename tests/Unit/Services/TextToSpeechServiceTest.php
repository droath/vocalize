<?php

declare(strict_types=1);

use Droath\Vocalize\Enums\Provider;
use Illuminate\Support\Facades\Queue;
use Droath\Vocalize\Services\QuotaService;
use Droath\Vocalize\Jobs\SynthesizeTextJob;
use Droath\Vocalize\Services\ConfigService;
use Droath\Vocalize\Services\ChunkingService;
use Droath\Vocalize\Providers\DeepgramProvider;
use Droath\Vocalize\Services\TextToSpeechService;
use Droath\Vocalize\Contracts\TextToSpeechProvider;
use Droath\Vocalize\Providers\GoogleCloudTtsProvider;

beforeEach(function () {
    // Mock the provider
    $this->provider = Mockery::mock(TextToSpeechProvider::class);
    $this->provider->shouldReceive('getName')->andReturn(Provider::DEEPGRAM);
    $this->provider->shouldReceive('getCharacterLimit')->andReturn(2000);

    // Mock the chunking service
    $this->chunkingService = Mockery::mock(ChunkingService::class);

    // Mock the quota service
    $this->quotaService = Mockery::mock(QuotaService::class);

    // Mock the config service
    $this->configService = Mockery::mock(ConfigService::class);
    $this->configService->shouldReceive('getDefaultProvider')->andReturn(Provider::DEEPGRAM);

    // Bind the mocked provider in the container so provider() method can resolve it
    app()->instance(DeepgramProvider::class, $this->provider);

    // Create the service with mocked dependencies
    $this->service = new TextToSpeechService(
        $this->chunkingService,
        $this->quotaService,
        $this->configService
    );
});

afterEach(function () {
    Mockery::close();
});

test('synthesize processes single chunk when text is within limit', function () {
    $text = 'Short text within limit';

    // Expect no chunking when text is short
    $this->chunkingService
        ->shouldNotReceive('chunkText');

    // Provider should be called once (provider handles file storage)
    $this->provider
        ->shouldReceive('synthesize')
        ->once()
        ->with($text, [])
        ->andReturn('tts/1/2024-01-01/test.mp3');

    $result = $this->service->synthesize($text);

    expect($result)
        ->toBeString()
        ->toBe('tts/1/2024-01-01/test.mp3');
});

test('synthesize processes multiple chunks when text exceeds limit', function () {
    $longText = str_repeat('a', 3000); // Exceeds 2000 character limit

    // Expect chunking when text exceeds limit
    $chunk1 = str_repeat('a', 1500);
    $chunk2 = str_repeat('a', 1500);

    $this->chunkingService
        ->shouldReceive('chunkText')
        ->once()
        ->with($longText, 2000)
        ->andReturn([$chunk1, $chunk2]);

    // Provider should be called for each chunk (provider handles file storage)
    $this->provider
        ->shouldReceive('synthesize')
        ->once()
        ->with($chunk1, [])
        ->andReturn('tts/1/2024-01-01/test1.mp3');

    $this->provider
        ->shouldReceive('synthesize')
        ->once()
        ->with($chunk2, [])
        ->andReturn('tts/1/2024-01-01/test2.mp3');

    $result = $this->service->synthesize($longText);

    expect($result)
        ->toBeArray()
        ->toHaveCount(2)
        ->toContain('tts/1/2024-01-01/test1.mp3')
        ->toContain('tts/1/2024-01-01/test2.mp3');
});

test('synthesize dispatches job when queue method is called', function () {
    Queue::fake();

    $text = 'Hello world';
    $options = ['voice' => 'aura-asteria-en'];
    $context = ['user_id' => 1];

    // Call with queue()
    $result = $this->service->queue($context)->synthesize($text, $options);

    // Should return null when queued
    expect($result)->toBeNull();

    // Should dispatch the job with context and Provider enum
    Queue::assertPushed(SynthesizeTextJob::class, function ($job) use ($text, $options, $context) {
        return $job->text === $text
            && $job->options === $options
            && $job->context === $context;
        // Note: Provider is stored internally as private readonly property
    });
});

test('synthesize dispatches job with empty context when no context provided', function () {
    Queue::fake();

    $text = 'Hello world';

    // Call queue() without context
    $result = $this->service->queue()->synthesize($text);

    // Should return null when queued
    expect($result)->toBeNull();

    // Should dispatch the job with empty context and Provider enum
    Queue::assertPushed(SynthesizeTextJob::class, function ($job) use ($text) {
        return $job->text === $text
            && $job->context === [];
        // Note: Provider is stored internally as private readonly property
    });
});

test('synthesize processes synchronously when queue not called', function () {
    $text = 'Hello world';

    $this->provider
        ->shouldReceive('synthesize')
        ->once()
        ->with($text, [])
        ->andReturn('tts/1/2024-01-01/test.mp3');

    // Call without queue()
    $result = $this->service->synthesize($text);

    // Should return string for single chunk
    expect($result)
        ->toBeString()
        ->toBe('tts/1/2024-01-01/test.mp3');
});

test('provider method throws TypeError for string provider', function () {
    // Create service manually with mocked dependencies
    $provider = Mockery::mock(TextToSpeechProvider::class);
    $provider->shouldReceive('getName')->andReturn(Provider::DEEPGRAM);
    app()->instance(DeepgramProvider::class, $provider);

    $chunkingService = Mockery::mock(ChunkingService::class);
    $quotaService = Mockery::mock(QuotaService::class);
    $configService = Mockery::mock(ConfigService::class);
    $configService->shouldReceive('getDefaultProvider')->andReturn(Provider::DEEPGRAM);

    $service = new TextToSpeechService($chunkingService, $quotaService, $configService);

    // Attempt to switch provider using string should throw TypeError
    expect(fn () => $service->provider('google'))
        ->toThrow(TypeError::class);
});

test('provider method allows runtime provider switching with enum', function () {
    $deepgramProvider = Mockery::mock(DeepgramProvider::class);
    $deepgramProvider->shouldReceive('getName')->andReturn(Provider::DEEPGRAM);
    $deepgramProvider->shouldReceive('getCharacterLimit')->andReturn(2000);

    $googleProvider = Mockery::mock(GoogleCloudTtsProvider::class);
    $googleProvider->shouldReceive('getName')->andReturn(Provider::GOOGLE);

    // Bind both providers in container for runtime switching
    app()->instance(DeepgramProvider::class, $deepgramProvider);
    app()->instance(GoogleCloudTtsProvider::class, $googleProvider);

    // Create service manually with mocked dependencies
    $chunkingService = Mockery::mock(ChunkingService::class);
    $quotaService = Mockery::mock(QuotaService::class);
    $configService = Mockery::mock(ConfigService::class);
    $configService->shouldReceive('getDefaultProvider')->andReturn(Provider::DEEPGRAM);

    $service = new TextToSpeechService($chunkingService, $quotaService, $configService);

    // Switch provider using enum
    $result = $service->provider(Provider::GOOGLE);

    expect($result)
        ->toBeInstanceOf(TextToSpeechService::class);
});

test('provider method throws TypeError for invalid provider type', function () {
    // Create service manually with mocked dependencies
    $provider = Mockery::mock(TextToSpeechProvider::class);
    $provider->shouldReceive('getName')->andReturn(Provider::DEEPGRAM);
    app()->instance(DeepgramProvider::class, $provider);

    $chunkingService = Mockery::mock(ChunkingService::class);
    $quotaService = Mockery::mock(QuotaService::class);
    $configService = Mockery::mock(ConfigService::class);
    $configService->shouldReceive('getDefaultProvider')->andReturn(Provider::DEEPGRAM);

    $service = new TextToSpeechService($chunkingService, $quotaService, $configService);

    // Should throw TypeError for string instead of Provider enum
    expect(fn () => $service->provider('invalid-provider'))
        ->toThrow(TypeError::class);
});

test('voices method returns provider voice list', function () {
    $expectedVoices = [
        ['name' => 'aura-asteria-en', 'language' => 'en'],
        ['name' => 'aura-luna-en', 'language' => 'en'],
    ];

    $this->provider
        ->shouldReceive('getVoices')
        ->once()
        ->andReturn($expectedVoices);

    $result = $this->service->voices();

    expect($result)
        ->toBeArray()
        ->toBe($expectedVoices);
});

test('state resets after synthesis to prevent leakage', function () {
    Queue::fake();

    $text = 'Hello world';

    // First call with queue and context
    $this->service->queue(['user_id' => 1])->synthesize($text);

    // Second call without queue should process synchronously
    $this->provider
        ->shouldReceive('synthesize')
        ->once()
        ->with($text, [])
        ->andReturn('tts/1/2024-01-01/test.mp3');

    $result = $this->service->synthesize($text);

    // Second call should return string (synchronous), not null
    expect($result)->toBeString();

    // Only one job should be dispatched (from first call)
    Queue::assertPushed(SynthesizeTextJob::class);
});

test('fluent interface can chain queue with context', function () {
    Queue::fake();

    $text = 'Hello world';
    $context = ['user_id' => 1, 'tenant_id' => 5];

    // Chain queue with context
    $result = $this->service
        ->queue($context)
        ->synthesize($text);

    expect($result)->toBeNull();

    Queue::assertPushed(SynthesizeTextJob::class, function ($job) use ($context) {
        return $job->context === $context;
    });
});

test('checkQuota delegates to QuotaService', function () {
    $userId = 1;
    $estimatedSize = 1024;

    $this->quotaService
        ->shouldReceive('checkQuota')
        ->once()
        ->with($userId, $estimatedSize);

    $this->service->checkQuota($userId, $estimatedSize);

    expect(true)->toBeTrue(); // Passes if no exception
});

test('queue accepts multiple context fields', function () {
    Queue::fake();

    $text = 'Test';
    $context = [
        'user_id' => 1,
        'tenant_id' => 5,
        'request_id' => 'abc123',
        'feature_flag' => 'premium',
    ];

    $this->service->queue($context)->synthesize($text);

    Queue::assertPushed(SynthesizeTextJob::class, function ($job) use ($context) {
        return $job->context === $context
            && $job->context['user_id'] === 1
            && $job->context['tenant_id'] === 5
            && $job->context['request_id'] === 'abc123'
            && $job->context['feature_flag'] === 'premium';
    });
});
