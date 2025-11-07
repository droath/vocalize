<?php

declare(strict_types=1);

namespace Droath\Vocalize\Contracts;

use Droath\Vocalize\Enums\Provider;

/**
 * Text-to-Speech Provider Interface
 *
 * Defines the contract that all TTS providers must implement. Providers are
 * responsible for communicating with external TTS APIs, managing voice lists,
 * and enforcing character limits.
 *
 * This interface follows the Adapter pattern, allowing the package to support
 * multiple TTS services through a unified interface.
 *
 * @example
 * class CustomProvider implements TextToSpeechProvider
 * {
 *     public function synthesize(string $text, array $options = []): string
 *     {
 *         // Call external API and return file path
 *         return 'path/to/audio.mp3';
 *     }
 *
 *     public function getName(): Provider
 *     {
 *         return Provider::DEEPGRAM;
 *     }
 * }
 */
interface TextToSpeechProvider
{
    /**
     * Synthesize text to speech
     *
     * Sends the provided text to the TTS provider's API for synthesis.
     * The text should be within the provider's character limit, or this
     * method may throw an exception.
     *
     * @param string $text The text to synthesize into speech
     * @param array<string, mixed> $options Provider-specific options (voice, model, format, etc.)
     *
     * @return string The file path or URL of the generated audio file
     *
     * @throws \Droath\Vocalize\Exceptions\ProviderException If the API request fails or limits are exceeded
     *
     * @example
     * $filePath = $provider->synthesize('Hello world', [
     *     'voice' => 'aura-asteria-en',
     *     'model' => 'aura-2',
     * ]);
     */
    public function synthesize(string $text, array $options = []): string;

    /**
     * Get available voices from the provider
     *
     * Retrieves the list of available voices/models from the TTS provider.
     * Results should be cached to avoid excessive API calls.
     *
     * @return array<int, array<string, mixed>> Array of voice information
     *
     * @throws \Droath\Vocalize\Exceptions\ProviderException If the API request fails
     *
     * @example
     * $voices = $provider->getVoices();
     * // Returns: [
     * //     ['name' => 'aura-asteria-en', 'language' => 'en'],
     * //     ['name' => 'aura-luna-en', 'language' => 'en'],
     * // ]
     */
    public function getVoices(): array;

    /**
     * Get the maximum character limit for this provider
     *
     * Returns the maximum number of characters that can be synthesized
     * in a single API request. This is used by the chunking service to
     * split text appropriately.
     *
     * @return int The maximum character count per request
     *
     * @example
     * $limit = $provider->getCharacterLimit(); // 2000 for Deepgram
     */
    public function getCharacterLimit(): int;

    /**
     * Get the provider's enum identifier
     *
     * Returns the Provider enum case identifying this provider. This enum
     * provides type-safe provider identification throughout the package.
     *
     * @return Provider The provider's enum identifier
     *
     * @example
     * $provider = Provider::DEEPGRAM;
     * $name = $provider->getName(); // Provider::DEEPGRAM
     * $displayName = $provider->getDisplayName(); // 'Deepgram'
     * $stringValue = $provider->value; // 'deepgram'
     */
    public function getName(): Provider;
}
