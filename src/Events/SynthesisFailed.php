<?php

declare(strict_types=1);

namespace Droath\Vocalize\Events;

use Droath\Vocalize\Enums\Provider;
use Illuminate\Queue\SerializesModels;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Synthesis Failed Event
 *
 * Dispatched when text-to-speech synthesis fails due to an error.
 * This event captures error details and context for debugging and
 * error handling by event listeners.
 *
 * Useful for sending error notifications, logging failures, or
 * updating UI components with error messages.
 *
 * The context array provides flexible metadata passing, allowing you to
 * extract user IDs, tenant IDs, request IDs, or any custom data needed
 * by your event listeners for error tracking and reporting.
 *
 * @example
 * Event::listen(SynthesisFailed::class, function ($event) {
 *     $userId = $event->context['user_id'] ?? null;
 *     $tenantId = $event->context['tenant_id'] ?? null;
 *     Log::error("Synthesis failed", [
 *         'user_id' => $userId,
 *         'tenant_id' => $tenantId,
 *         'provider' => $event->provider->value, // 'deepgram' or 'google'
 *         'provider_name' => $event->provider->getDisplayName(), // 'Deepgram' or 'Google Cloud TTS'
 *         'error' => $event->error
 *     ]);
 *     // Send error notification, update UI, etc.
 * });
 */
class SynthesisFailed
{
    use Dispatchable;
    use SerializesModels;

    /**
     * Create a new SynthesisFailed event instance
     *
     * @param array<string, mixed> $context Context data for the synthesis operation (e.g., user_id, tenant_id, request_id)
     * @param string $text The text that failed to synthesize
     * @param Provider $provider The TTS provider that was used (Provider::DEEPGRAM, Provider::GOOGLE)
     * @param string $error The error message describing what went wrong
     * @param array<string, mixed> $errorContext Additional error context for debugging
     *
     * @example
     * // With Provider enum
     * new SynthesisFailed(
     *     context: ['user_id' => 1, 'tenant_id' => 5, 'request_id' => 'abc-123'],
     *     text: 'Hello world',
     *     provider: Provider::DEEPGRAM,
     *     error: 'API rate limit exceeded',
     *     errorContext: ['status_code' => 429, 'retry_after' => 60]
     * );
     * @example
     * // Extracting data in a listener
     * Event::listen(SynthesisFailed::class, function ($event) {
     *     $userId = $event->context['user_id'] ?? null;
     *     $providerName = $event->provider->getDisplayName(); // 'Deepgram'
     *     if ($userId) {
     *         // Notify user about the failure
     *     }
     * });
     */
    public function __construct(
        public readonly array $context,
        public readonly string $text,
        public readonly Provider $provider,
        public readonly string $error,
        public readonly array $errorContext = []
    ) {}
}
