<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Droath\Vocalize\Events\SynthesisFailed;
use Droath\Vocalize\Events\TextSynthesized;
use Droath\Vocalize\Jobs\SynthesizeTextJob;
use Droath\Vocalize\Services\TextToSpeechService;

beforeEach(function () {
    // Configure test environment
    config([
        'vocalize.queue' => 'test-queue',
        'vocalize.default' => 'deepgram',
        'vocalize.storage.disk' => 'local',
    ]);

    // Fake the event dispatcher
    Event::fake([
        TextSynthesized::class,
        SynthesisFailed::class,
    ]);

    // Fake storage for file size calculations
    Storage::fake('local');
});

test('synthesize text job can be dispatched correctly', function () {
    // Arrange
    Queue::fake();

    $text = 'Hello world';
    $options = ['voice' => 'aura-asteria-en'];
    $context = ['user_id' => 1];
    $provider = 'deepgram';

    // Act
    SynthesizeTextJob::dispatch($text, $options, $context, $provider);

    // Assert
    Queue::assertPushed(SynthesizeTextJob::class, function ($job) use ($text, $options, $context, $provider) {
        return $job->text === $text
            && $job->options === $options
            && $job->context === $context
            && $job->provider === $provider;
    });
});

test('job dispatches text synthesized event on success', function () {
    // Arrange
    $text = 'Hello world';
    $options = ['voice' => 'aura-asteria-en'];
    $context = ['user_id' => 1];
    $provider = 'deepgram';

    // Create fake files to simulate synthesis output
    Storage::disk('local')->put('tts/1/2024-01-01/file1.mp3', str_repeat('a', 1024)); // 1KB
    Storage::disk('local')->put('tts/1/2024-01-01/file2.mp3', str_repeat('b', 2048)); // 2KB

    $mockService = $this->mock(TextToSpeechService::class, function ($mock) {
        $mock->expects('provider')->with('deepgram')->andReturnSelf();
        $mock->expects('synthesize')
            ->with('Hello world', ['voice' => 'aura-asteria-en'])
            ->andReturn(['tts/1/2024-01-01/file1.mp3', 'tts/1/2024-01-01/file2.mp3']);
    });

    $job = new SynthesizeTextJob($text, $options, $context, $provider);

    // Act
    $job->handle($mockService);

    // Assert
    Event::assertDispatched(TextSynthesized::class, function ($event) use ($context, $provider, $options) {
        return $event->context === $context
            && $event->provider === $provider
            && $event->options === $options
            && count($event->fileUrls) === 2
            && $event->totalSize > 0
            && $event->processingTime > 0;
    });
});

test('job dispatches synthesis failed event on exception', function () {
    // Arrange
    $text = 'Hello world';
    $options = ['voice' => 'aura-asteria-en'];
    $context = ['user_id' => 1];
    $provider = 'deepgram';

    $mockService = $this->mock(TextToSpeechService::class, function ($mock) {
        $mock->expects('provider')->with('deepgram')->andReturnSelf();
        $mock->expects('synthesize')
            ->with('Hello world', ['voice' => 'aura-asteria-en'])
            ->andThrow(new Exception('Synthesis failed'));
    });

    $job = new SynthesizeTextJob($text, $options, $context, $provider);

    // Act & Assert: Exception should be caught and event dispatched
    try {
        $job->handle($mockService);
    } catch (Exception $e) {
        // Exception is re-thrown after event dispatch
    }

    Event::assertDispatched(SynthesisFailed::class, function ($event) use ($context, $text, $provider) {
        return $event->context === $context
            && $event->text === $text
            && $event->provider === $provider
            && $event->error === 'Synthesis failed';
    });
});

test('text synthesized event has correct payload structure', function () {
    // Arrange
    $context = ['user_id' => 1, 'tenant_id' => 5];
    $fileUrls = ['tts/1/2024-01-01/file1.mp3', 'tts/1/2024-01-01/file2.mp3'];
    $provider = 'deepgram';
    $options = ['voice' => 'aura-asteria-en'];
    $totalSize = 102400;
    $processingTime = 2.5;

    // Act
    $event = new TextSynthesized($context, $fileUrls, $provider, $options, $totalSize, $processingTime);

    // Assert
    expect($event->context)->toBe($context)
        ->and($event->context['user_id'])->toBe(1)
        ->and($event->context['tenant_id'])->toBe(5)
        ->and($event->fileUrls)->toBe($fileUrls)
        ->and($event->provider)->toBe($provider)
        ->and($event->options)->toBe($options)
        ->and($event->totalSize)->toBe($totalSize)
        ->and($event->processingTime)->toBe($processingTime);
});

test('synthesis failed event has correct payload structure', function () {
    // Arrange
    $context = ['user_id' => 1, 'request_id' => 'abc123'];
    $text = 'Hello world';
    $provider = 'deepgram';
    $error = 'Provider API returned 500';
    $errorContext = ['status_code' => 500, 'response' => 'Internal Server Error'];

    // Act
    $event = new SynthesisFailed($context, $text, $provider, $error, $errorContext);

    // Assert
    expect($event->context)->toBe($context)
        ->and($event->context['user_id'])->toBe(1)
        ->and($event->context['request_id'])->toBe('abc123')
        ->and($event->text)->toBe($text)
        ->and($event->provider)->toBe($provider)
        ->and($event->error)->toBe($error)
        ->and($event->errorContext)->toBe($errorContext);
});

test('job uses configured queue name from config', function () {
    // Arrange
    config(['vocalize.queue' => 'custom-queue']);

    $job = new SynthesizeTextJob('Hello', [], [], 'deepgram');

    // Assert: Job should use queue name from config
    expect($job->queue)->toBe('custom-queue');
});

test('job can be created with empty context', function () {
    // Arrange & Act
    $job = new SynthesizeTextJob('Hello world', ['voice' => 'test'], [], 'deepgram');

    // Assert
    expect($job->context)->toBe([])
        ->and($job->text)->toBe('Hello world')
        ->and($job->options)->toBe(['voice' => 'test'])
        ->and($job->provider)->toBe('deepgram');
});

test('job passes context through to events on success', function () {
    // Arrange
    $context = [
        'user_id' => 1,
        'tenant_id' => 5,
        'request_id' => 'xyz789',
        'feature_flag' => 'premium',
    ];

    Storage::disk('local')->put('tts/file.mp3', 'data');

    $mockService = $this->mock(TextToSpeechService::class, function ($mock) {
        $mock->expects('provider')->with('deepgram')->andReturnSelf();
        $mock->expects('synthesize')->andReturn('tts/file.mp3');
    });

    $job = new SynthesizeTextJob('Test', [], $context, 'deepgram');

    // Act
    $job->handle($mockService);

    // Assert: Event should receive exact context
    Event::assertDispatched(TextSynthesized::class, function ($event) use ($context) {
        return $event->context === $context
            && $event->context['user_id'] === 1
            && $event->context['tenant_id'] === 5
            && $event->context['request_id'] === 'xyz789'
            && $event->context['feature_flag'] === 'premium';
    });
});

test('job passes context through to events on failure', function () {
    // Arrange
    $context = [
        'user_id' => 42,
        'organization_id' => 10,
    ];

    $mockService = $this->mock(TextToSpeechService::class, function ($mock) {
        $mock->expects('provider')->with('deepgram')->andReturnSelf();
        $mock->expects('synthesize')->andThrow(new Exception('API error'));
    });

    $job = new SynthesizeTextJob('Test', [], $context, 'deepgram');

    // Act
    try {
        $job->handle($mockService);
    } catch (Exception $e) {
        // Expected
    }

    // Assert: Event should receive exact context
    Event::assertDispatched(SynthesisFailed::class, function ($event) use ($context) {
        return $event->context === $context
            && $event->context['user_id'] === 42
            && $event->context['organization_id'] === 10;
    });
});
