<?php

declare(strict_types=1);

namespace Droath\Vocalize\Providers;

use Exception;
use Illuminate\Support\Str;
use Droath\Vocalize\Enums\Provider;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Storage;
use Droath\Vocalize\Contracts\HttpClient;
use Droath\Vocalize\Exceptions\ProviderException;
use Droath\Vocalize\Contracts\TextToSpeechProvider;

/**
 * Deepgram Text-to-Speech Provider
 *
 * Implements the TextToSpeechProvider interface for Deepgram's TTS API.
 * Handles API authentication, text synthesis, voice list caching, and
 * character limit enforcement.
 *
 * Deepgram Specifications:
 * - Character limit: 2,000 characters per request
 * - Models: Aura-2, Aura-1
 * - Error code 413 when character limit is exceeded
 * - API endpoint: https://api.deepgram.com/v1/speak
 *
 * @see https://developers.deepgram.com/docs/text-to-speech
 */
class DeepgramProvider implements TextToSpeechProvider
{
    /**
     * Deepgram character limit per request
     */
    private const CHARACTER_LIMIT = 2000;

    /**
     * Cache key for voice list
     */
    private const CACHE_KEY = 'vocalize.voices.deepgram';

    /**
     * Create a new DeepgramProvider instance
     *
     * @param HttpClient $httpClient The HTTP client for API communication
     */
    public function __construct(
        private readonly HttpClient $httpClient
    ) {}

    /**
     * Synthesize text to speech using Deepgram API
     *
     * @param string $text The text to synthesize (max 2000 characters)
     * @param array<string, mixed> $options Options including 'voice' and 'model'
     *
     * @return string The storage path of the generated audio file
     *
     * @throws ProviderException If the API request fails or character limit is exceeded
     */
    public function synthesize(string $text, array $options = []): string
    {
        $endpoint = Config::get('vocalize.providers.deepgram.endpoint');
        $apiKey = Config::get('vocalize.providers.deepgram.key');

        try {
            $response = $this->httpClient->post($endpoint, [
                'headers' => [
                    'Authorization' => 'Token '.$apiKey,
                    'Content-Type' => 'application/json',
                ],
                'json' => array_merge([
                    'text' => $text,
                ], $options),
            ]);

            if (! $response->isSuccessful()) {
                if ($response->getStatusCode() === 413) {
                    throw new ProviderException(
                        message: 'Character limit exceeded. Maximum '.self::CHARACTER_LIMIT.' characters allowed.',
                        provider: $this->getName()->value,
                        context: [
                            'text_length' => mb_strlen($text),
                            'limit' => self::CHARACTER_LIMIT,
                            'status_code' => 413,
                        ]
                    );
                }

                throw new ProviderException(
                    message: 'Deepgram API request failed: '.$response->getBody(),
                    provider: $this->getName()->value,
                    context: [
                        'status_code' => $response->getStatusCode(),
                        'response' => $response->getBody(),
                    ]
                );
            }

            $filename = $this->generateFilename($options);
            $audioData = $response->getBody();

            Storage::disk(Config::get('vocalize.storage.disk', 'local'))
                ->put($filename, $audioData);

            return $filename;
        } catch (ProviderException $e) {
            throw $e;
        } catch (Exception $e) {
            throw new ProviderException(
                message: 'Failed to synthesize text: '.$e->getMessage(),
                provider: $this->getName()->value,
                context: [
                    'error' => $e->getMessage(),
                ],
                previous: $e
            );
        }
    }

    /**
     * Get available voices from Deepgram API
     *
     * Results are cached for the configured TTL (default 7 days) to minimize
     * API calls and improve performance.
     *
     * @return array<int, array<string, mixed>> List of available voices
     *
     * @throws ProviderException If the API request fails
     */
    public function getVoices(): array
    {
        $ttl = Config::get('vocalize.cache.voice_list_ttl', 10080); // 7 days in minutes

        return Cache::remember(
            self::CACHE_KEY,
            $ttl,
            fn () => $this->fetchVoicesFromApi()
        );
    }

    /**
     * Get the Deepgram character limit
     *
     * @return int The maximum characters per request (2000)
     */
    public function getCharacterLimit(): int
    {
        return self::CHARACTER_LIMIT;
    }

    /**
     * Get the provider name
     *
     * Returns the Provider enum case for Deepgram, providing type-safe
     * provider identification throughout the application.
     *
     * @return Provider The provider enum (Provider::DEEPGRAM)
     *
     * @example
     * $provider = $deepgram->getName();
     * // Returns: Provider::DEEPGRAM
     * // Access backing value: $provider->value === 'deepgram'
     */
    public function getName(): Provider
    {
        return Provider::DEEPGRAM;
    }

    /**
     * Fetch TTS models/voices from Deepgram API
     *
     * Uses the Deepgram models API endpoint to retrieve all available TTS models.
     * Returns only the TTS models from the response, filtering out STT models.
     *
     * @return array<int, array<string, mixed>> List of available TTS models
     *
     * @throws ProviderException If the API request fails
     *
     * @see https://developers.deepgram.com/reference/manage/models/list
     */
    private function fetchVoicesFromApi(): array
    {
        $endpoint = 'https://api.deepgram.com/v1/models';
        $apiKey = Config::get('vocalize.providers.deepgram.key');

        try {
            $response = $this->httpClient->get($endpoint, [
                'headers' => [
                    'Authorization' => "Token {$apiKey}",
                ],
            ]);

            if (! $response->isSuccessful()) {
                throw new ProviderException(
                    message: 'Failed to fetch models from Deepgram API',
                    provider: $this->getName()->value,
                    context: [
                        'status_code' => $response->getStatusCode(),
                        'response' => $response->getBody(),
                    ]
                );
            }

            json_encode($response->getBody(), JSON_THROW_ON_ERROR);
            $data = json_decode($response->getBody(), true, 512, JSON_THROW_ON_ERROR);

            // The API returns both 'stt' and 'tts' arrays, we only need 'tts'
            return $data['tts'] ?? [];
        } catch (ProviderException $e) {
            throw $e;
        } catch (Exception $e) {
            throw new ProviderException(
                message: 'Failed to fetch voices: '.$e->getMessage(),
                provider: $this->getName()->value,
                context: [
                    'error' => $e->getMessage(),
                ],
                previous: $e
            );
        }
    }

    /**
     * Generate a unique filename for the audio file
     *
     * @param array<string, mixed> $options Synthesis options
     *
     * @return string The generated filename path
     */
    private function generateFilename(array $options): string
    {
        $basePath = Config::get('vocalize.storage.path', 'tts');
        $voice = $options['voice'] ?? 'default';
        $timestamp = now()->format('Y-m-d_His');
        $uniqueId = Str::random(8);

        return "{$basePath}/{$voice}/{$timestamp}_{$uniqueId}.mp3";
    }
}
