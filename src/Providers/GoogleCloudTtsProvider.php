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
 * Google Cloud Text-to-Speech Provider
 *
 * Implements the TextToSpeechProvider interface for Google Cloud's TTS API.
 * Handles API authentication using service account credentials, text synthesis,
 * voice list caching, and character limit enforcement.
 *
 * Google Cloud TTS Specifications:
 * - Character limit: 5,000 characters per request
 * - Authentication: Service account credentials (JSON file)
 * - API endpoint: https://texttospeech.googleapis.com/v1/text:synthesize
 * - Audio format: MP3 (default), LINEAR16, OGG_OPUS, etc.
 *
 * @see https://cloud.google.com/text-to-speech/docs
 */
class GoogleCloudTtsProvider implements TextToSpeechProvider
{
    /**
     * Google Cloud TTS character limit per request
     */
    private const CHARACTER_LIMIT = 5000;

    /**
     * Cache key for voice list
     */
    private const CACHE_KEY = 'vocalize.voices.google';

    /**
     * Google Cloud TTS API base URL
     */
    private const API_BASE_URL = 'https://texttospeech.googleapis.com/v1';

    /**
     * Create a new GoogleCloudTtsProvider instance
     *
     * @param HttpClient $httpClient The HTTP client for API communication
     */
    public function __construct(
        private readonly HttpClient $httpClient
    ) {}

    /**
     * Synthesize text to speech using Google Cloud TTS API
     *
     * @param string $text The text to synthesize (max 5000 characters)
     * @param array<string, mixed> $options Options including 'voice', 'languageCode', 'audioEncoding'
     *
     * @return string The storage path of the generated audio file
     *
     * @throws ProviderException If the API request fails or character limit is exceeded
     */
    public function synthesize(string $text, array $options = []): string
    {
        if (mb_strlen($text) > self::CHARACTER_LIMIT) {
            throw new ProviderException(
                message: 'Character limit exceeded. Maximum '.self::CHARACTER_LIMIT.' characters allowed.',
                provider: $this->getName()->value,
                context: [
                    'text_length' => mb_strlen($text),
                    'limit' => self::CHARACTER_LIMIT,
                ]
            );
        }

        try {
            $accessToken = $this->getAccessToken();
            $endpoint = self::API_BASE_URL.'/text:synthesize';

            $requestBody = [
                'input' => [
                    'text' => $text,
                ],
                'voice' => [
                    'name' => $options['voice'] ?? 'en-US-Standard-A',
                    'languageCode' => $options['languageCode'] ?? 'en-US',
                ],
                'audioConfig' => [
                    'audioEncoding' => $options['audioEncoding'] ?? 'MP3',
                ],
            ];

            $response = $this->httpClient->post($endpoint, [
                'headers' => [
                    'Authorization' => 'Bearer '.$accessToken,
                    'Content-Type' => 'application/json',
                ],
                'json' => $requestBody,
            ]);

            if (! $response->isSuccessful()) {
                throw new ProviderException(
                    message: 'Google Cloud TTS API request failed: '.$response->getBody(),
                    provider: $this->getName()->value,
                    context: [
                        'status_code' => $response->getStatusCode(),
                        'response' => $response->getBody(),
                    ]
                );
            }

            $responseData = json_decode($response->getBody(), true);

            if (! isset($responseData['audioContent'])) {
                throw new ProviderException(
                    message: 'Invalid API response: missing audioContent field',
                    provider: $this->getName()->value,
                    context: [
                        'response' => $response->getBody(),
                    ]
                );
            }

            $audioData = base64_decode($responseData['audioContent'], true);

            if ($audioData === false) {
                throw new ProviderException(
                    message: 'Failed to decode audio content from API response',
                    provider: $this->getName()->value,
                    context: []
                );
            }

            $filename = $this->generateFilename($options);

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
     * Get available voices from Google Cloud TTS API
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
     * Get the Google Cloud TTS character limit
     *
     * @return int The maximum characters per request (5000)
     */
    public function getCharacterLimit(): int
    {
        return self::CHARACTER_LIMIT;
    }

    /**
     * Get the provider name
     *
     * Returns the Provider enum case for Google Cloud TTS, providing type-safe
     * provider identification throughout the application.
     *
     * @return Provider The provider enum (Provider::GOOGLE)
     *
     * @example
     * $provider = $google->getName();
     * // Returns: Provider::GOOGLE
     * // Access backing value: $provider->value === 'google'
     */
    public function getName(): Provider
    {
        return Provider::GOOGLE;
    }

    /**
     * Fetch voices from Google Cloud TTS API
     *
     * @return array<int, array<string, mixed>> List of available voices
     *
     * @throws ProviderException If the API request fails
     */
    private function fetchVoicesFromApi(): array
    {
        try {
            $accessToken = $this->getAccessToken();
            $endpoint = self::API_BASE_URL.'/voices';

            $response = $this->httpClient->get($endpoint, [
                'headers' => [
                    'Authorization' => 'Bearer '.$accessToken,
                ],
            ]);

            if (! $response->isSuccessful()) {
                throw new ProviderException(
                    message: 'Failed to fetch voices from Google Cloud TTS API',
                    provider: $this->getName()->value,
                    context: [
                        'status_code' => $response->getStatusCode(),
                        'response' => $response->getBody(),
                    ]
                );
            }

            $data = json_decode($response->getBody(), true);

            return $data['voices'] ?? [];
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
     * Get OAuth2 access token from service account credentials
     *
     * This method reads the service account JSON credentials file and generates
     * an OAuth2 access token for authenticating with Google Cloud APIs.
     *
     * Note: In a production environment, you should use Google's official client
     * library for proper token management and caching. This is a simplified
     * implementation for demonstration purposes.
     *
     * @return string The OAuth2 access token
     *
     * @throws ProviderException If credentials file is not found or token generation fails
     */
    private function getAccessToken(): string
    {
        $credentialsPath = Config::get('vocalize.providers.google.credentials');

        if (empty($credentialsPath)) {
            throw new ProviderException(
                message: 'Google Cloud credentials path not configured',
                provider: $this->getName()->value,
                context: [
                    'config_key' => 'vocalize.providers.google.credentials',
                ]
            );
        }

        if (! file_exists($credentialsPath)) {
            throw new ProviderException(
                message: 'Google Cloud credentials file not found',
                provider: $this->getName()->value,
                context: [
                    'path' => $credentialsPath,
                ]
            );
        }

        // Read and parse credentials file
        $credentials = json_decode(file_get_contents($credentialsPath), true);

        if (! isset($credentials['client_email'], $credentials['private_key'])) {
            throw new ProviderException(
                message: 'Invalid Google Cloud credentials file format',
                provider: $this->getName()->value,
                context: [
                    'path' => $credentialsPath,
                ]
            );
        }

        // Create JWT for service account authentication
        $now = time();
        $jwt = [
            'iss' => $credentials['client_email'],
            'scope' => 'https://www.googleapis.com/auth/cloud-platform',
            'aud' => 'https://oauth2.googleapis.com/token',
            'exp' => $now + 3600,
            'iat' => $now,
        ];

        // Generate JWT signature
        $header = json_encode(['alg' => 'RS256', 'typ' => 'JWT']);
        $payload = json_encode($jwt);

        $base64UrlHeader = str_replace(['+', '/', '='], ['-', '_', ''], base64_encode($header));
        $base64UrlPayload = str_replace(['+', '/', '='], ['-', '_', ''], base64_encode($payload));

        $signature = '';
        openssl_sign(
            $base64UrlHeader.'.'.$base64UrlPayload,
            $signature,
            $credentials['private_key'],
            OPENSSL_ALGO_SHA256
        );

        $base64UrlSignature = str_replace(['+', '/', '='], ['-', '_', ''], base64_encode($signature));

        $jwtToken = $base64UrlHeader.'.'.$base64UrlPayload.'.'.$base64UrlSignature;

        // Exchange JWT for access token
        $tokenResponse = $this->httpClient->post('https://oauth2.googleapis.com/token', [
            'headers' => [
                'Content-Type' => 'application/x-www-form-urlencoded',
            ],
            'form_params' => [
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                'assertion' => $jwtToken,
            ],
        ]);

        if (! $tokenResponse->isSuccessful()) {
            throw new ProviderException(
                message: 'Failed to obtain Google Cloud access token',
                provider: $this->getName()->value,
                context: [
                    'status_code' => $tokenResponse->getStatusCode(),
                    'response' => $tokenResponse->getBody(),
                ]
            );
        }

        $tokenData = json_decode($tokenResponse->getBody(), true);

        if (! isset($tokenData['access_token'])) {
            throw new ProviderException(
                message: 'Invalid token response from Google OAuth2',
                provider: $this->getName()->value,
                context: [
                    'response' => $tokenResponse->getBody(),
                ]
            );
        }

        return $tokenData['access_token'];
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
