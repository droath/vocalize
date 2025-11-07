<?php

declare(strict_types=1);

namespace Droath\Vocalize\Facades;

use Droath\Vocalize\Enums\Provider;
use Illuminate\Support\Facades\Facade;
use Droath\Vocalize\Services\TextToSpeechService;

/**
 * Vocalize Facade
 *
 * Provides a fluent interface for text-to-speech synthesis operations.
 *
 * @method static TextToSpeechService queue(array $context = []) Enable queued processing with optional context
 * @method static TextToSpeechService provider(Provider $provider) Select TTS provider (required)
 * @method static string|array|null synthesize(string $text, array $options = []) Synthesize text to speech
 * @method static array voices() Get available voices for current provider
 * @method static void checkQuota(int $userId, int $estimatedSize) Check storage quota (call before synthesize if needed)
 *
 * @see TextToSpeechService
 */
class Vocalize extends Facade
{
    /**
     * Get the registered name of the component.
     */
    protected static function getFacadeAccessor(): string
    {
        return TextToSpeechService::class;
    }
}
