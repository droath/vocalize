<?php

declare(strict_types=1);

use Droath\Vocalize\Enums\Provider;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Droath\Vocalize\Contracts\Response;
use Illuminate\Support\Facades\Storage;
use Droath\Vocalize\Contracts\HttpClient;
use Droath\Vocalize\Providers\DeepgramProvider;
use Droath\Vocalize\Exceptions\ProviderException;

beforeEach(function () {
    // Set up config for tests
    Config::set('vocalize.providers.deepgram.key', 'test-api-key');
    Config::set('vocalize.providers.deepgram.endpoint', 'https://api.deepgram.com/v1/speak');
    Config::set('vocalize.cache.voice_list_ttl', 10080); // 7 days in minutes
    Config::set('vocalize.storage.disk', 'local'); // Use local disk for tests

    // Clear cache before each test
    Cache::flush();

    // Set up fake storage disk
    Storage::fake('local');
});

test('implements TextToSpeechProvider interface', function () {
    $httpClient = Mockery::mock(HttpClient::class);
    $provider = new DeepgramProvider($httpClient);

    expect($provider)->toBeInstanceOf(Droath\Vocalize\Contracts\TextToSpeechProvider::class);
});

test('getName returns Provider::DEEPGRAM enum', function () {
    $httpClient = Mockery::mock(HttpClient::class);
    $provider = new DeepgramProvider($httpClient);

    expect($provider->getName())
        ->toBeInstanceOf(Provider::class)
        ->toBe(Provider::DEEPGRAM)
        ->and($provider->getName()->value)->toBe('deepgram');
});

test('getCharacterLimit returns 2000', function () {
    $httpClient = Mockery::mock(HttpClient::class);
    $provider = new DeepgramProvider($httpClient);

    expect($provider->getCharacterLimit())->toBe(2000);
});

test('synthesize sends POST request to Deepgram API with correct headers', function () {
    $response = Mockery::mock(Response::class);
    $response->shouldReceive('isSuccessful')->andReturn(true);
    $response->shouldReceive('getBody')->andReturn('binary-audio-data');

    $httpClient = Mockery::mock(HttpClient::class);
    $httpClient->shouldReceive('post')
        ->once()
        ->withArgs(function ($url, $options) {
            return $url === 'https://api.deepgram.com/v1/speak'
                && isset($options['headers']['Authorization'])
                && $options['headers']['Authorization'] === 'Token test-api-key'
                && isset($options['headers']['Content-Type'])
                && $options['headers']['Content-Type'] === 'application/json'
                && isset($options['json']['text'])
                && $options['json']['text'] === 'Hello world';
        })
        ->andReturn($response);

    $provider = new DeepgramProvider($httpClient);
    $result = $provider->synthesize('Hello world');

    expect($result)->toBeString();
});

test('synthesize throws ProviderException on HTTP failure', function () {
    $httpClient = Mockery::mock(HttpClient::class);
    $httpClient->shouldReceive('post')
        ->once()
        ->andThrow(new ProviderException(
            'HTTP POST request failed',
            'GuzzleHttpClient',
            ['error' => 'Connection timeout']
        ));

    $provider = new DeepgramProvider($httpClient);

    expect(fn () => $provider->synthesize('Hello world'))
        ->toThrow(ProviderException::class);
});

test('synthesize handles 413 character limit error', function () {
    $response = Mockery::mock(Response::class);
    $response->shouldReceive('isSuccessful')->andReturn(false);
    $response->shouldReceive('getStatusCode')->andReturn(413);
    $response->shouldReceive('getBody')->andReturn('Character limit exceeded');

    $httpClient = Mockery::mock(HttpClient::class);
    $httpClient->shouldReceive('post')->once()->andReturn($response);

    $provider = new DeepgramProvider($httpClient);

    expect(fn () => $provider->synthesize('x'.str_repeat('y', 2100)))
        ->toThrow(ProviderException::class, 'Character limit exceeded');
});

test('getVoices caches voice list with correct cache key and TTL', function () {
    $response = Mockery::mock(Response::class);
    $response->shouldReceive('isSuccessful')->andReturn(true);
    // The provider expects the API response to have a 'tts' key with voices
    $response->shouldReceive('getBody')->andReturn(json_encode([
        'tts' => [
            ['name' => 'aura-asteria-en', 'language' => 'en'],
            ['name' => 'aura-luna-en', 'language' => 'en'],
        ],
    ]));

    $httpClient = Mockery::mock(HttpClient::class);
    $httpClient->shouldReceive('get')
        ->once() // Should only be called once due to caching
        ->andReturn($response);

    $provider = new DeepgramProvider($httpClient);

    // First call - should hit API
    $voices1 = $provider->getVoices();
    expect($voices1)->toBeArray()
        ->and($voices1)->toHaveCount(2);

    // Second call - should use cache
    $voices2 = $provider->getVoices();
    expect($voices2)->toBe($voices1);

    // Verify cache was set with correct key
    expect(Cache::has('vocalize.voices.deepgram'))->toBeTrue();
});

test('synthesize saves audio file to storage and returns path', function () {
    $response = Mockery::mock(Response::class);
    $response->shouldReceive('isSuccessful')->andReturn(true);
    $response->shouldReceive('getBody')->andReturn('binary-audio-data');

    $httpClient = Mockery::mock(HttpClient::class);
    $httpClient->shouldReceive('post')->once()->andReturn($response);

    $provider = new DeepgramProvider($httpClient);
    $filePath = $provider->synthesize('Hello world');

    expect($filePath)->toBeString()
        ->and(Storage::disk('local')->exists($filePath))->toBeTrue();
});
