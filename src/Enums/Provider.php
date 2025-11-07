<?php

declare(strict_types=1);

namespace Droath\Vocalize\Enums;

/**
 * Text-to-Speech Provider Enum
 *
 * Defines all available TTS providers in the Vocalize package. This backed enum
 * provides type-safe provider identification throughout the codebase while maintaining
 * compatibility with string-based configuration values.
 *
 * Using this enum provides:
 * - Type safety: Compile-time validation of provider names
 * - IDE support: Autocomplete for all available providers
 * - Refactoring: Easy to rename or add providers
 * - Maintainability: Single source of truth for valid providers
 *
 * The enum is backed by strings to allow seamless conversion from configuration
 * values and environment variables.
 *
 * @example
 * // Use in type hints
 * public function setProvider(Provider $provider): void
 *
 * // Get backing string value
 * $providerName = Provider::DEEPGRAM->value; // 'deepgram'
 *
 * // Create from string (for config parsing)
 * $provider = Provider::from('deepgram');
 *
 * // Get display name
 * $displayName = Provider::DEEPGRAM->getDisplayName(); // 'Deepgram'
 */
enum Provider: string
{
    /**
     * Deepgram TTS Provider
     *
     * Character limit: 2,000 characters per request
     * API: https://api.deepgram.com/v1/speak
     *
     * @see \Droath\Vocalize\Providers\DeepgramProvider
     */
    case DEEPGRAM = 'deepgram';

    /**
     * Google Cloud Text-to-Speech Provider
     *
     * Character limit: 5,000 characters per request
     * API: https://texttospeech.googleapis.com/v1
     *
     * @see \Droath\Vocalize\Providers\GoogleCloudTtsProvider
     */
    case GOOGLE = 'google';

    /**
     * Get the human-readable display name for the provider
     *
     * Returns a properly formatted name suitable for display in UI,
     * logs, and error messages.
     *
     * @return string The display name (e.g., 'Deepgram', 'Google Cloud TTS')
     *
     * @example
     * Provider::DEEPGRAM->getDisplayName(); // 'Deepgram'
     * Provider::GOOGLE->getDisplayName(); // 'Google Cloud TTS'
     */
    public function getDisplayName(): string
    {
        return match ($this) {
            self::DEEPGRAM => 'Deepgram',
            self::GOOGLE => 'Google Cloud TTS',
        };
    }
}
