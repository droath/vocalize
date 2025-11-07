<?php

declare(strict_types=1);

namespace Droath\Vocalize\Events;

use Droath\Vocalize\Enums\Provider;
use Illuminate\Queue\SerializesModels;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Text Synthesized Event
 *
 * Dispatched when text-to-speech synthesis completes successfully.
 * This event contains all generated file URLs and metadata about the
 * synthesis operation for consumption by event listeners.
 *
 * Particularly useful for Livewire components that need to update
 * the UI when async synthesis jobs complete.
 *
 * The context array provides flexible metadata passing, allowing you to
 * extract user IDs, tenant IDs, request IDs, or any custom data needed
 * by your event listeners.
 *
 * @example
 * Event::listen(TextSynthesized::class, function ($event) {
 *     $userId = $event->context['user_id'] ?? null;
 *     $tenantId = $event->context['tenant_id'] ?? null;
 *     Log::info("Synthesis completed", [
 *         'user_id' => $userId,
 *         'tenant_id' => $tenantId,
 *         'provider' => $event->provider->value, // 'deepgram' or 'google'
 *         'provider_name' => $event->provider->getDisplayName(), // 'Deepgram' or 'Google Cloud TTS'
 *         'file_count' => count($event->fileUrls)
 *     ]);
 *     // Update Livewire component, send notification, etc.
 * });
 */
class TextSynthesized
{
    use Dispatchable;
    use SerializesModels;

    /**
     * Create a new TextSynthesized event instance
     *
     * @param array<string, mixed> $context Context data for the synthesis operation (e.g., user_id, tenant_id, request_id)
     * @param array<int, string> $fileUrls Array of generated audio file URLs/paths
     * @param Provider $provider The TTS provider used (Provider::DEEPGRAM, Provider::GOOGLE)
     * @param array<string, mixed> $options The synthesis options used (voice, model, etc.)
     * @param int $totalSize Total size of all generated files in bytes
     * @param float $processingTime Time taken to process synthesis in seconds
     *
     * @example
     * // With Provider enum
     * new TextSynthesized(
     *     context: ['user_id' => 1, 'tenant_id' => 5, 'request_id' => 'abc-123'],
     *     fileUrls: ['tts/1/2024-01-01/abc.mp3', 'tts/1/2024-01-01/def.mp3'],
     *     provider: Provider::DEEPGRAM,
     *     options: ['voice' => 'aura-asteria-en'],
     *     totalSize: 204800,
     *     processingTime: 3.5
     * );
     * @example
     * // Extracting data in a listener
     * Event::listen(TextSynthesized::class, function ($event) {
     *     $userId = $event->context['user_id'] ?? null;
     *     $providerName = $event->provider->getDisplayName(); // 'Deepgram'
     *     if ($userId) {
     *         // Update user's synthesis history
     *     }
     * });
     */
    public function __construct(
        public readonly array $context,
        public readonly array $fileUrls,
        public readonly Provider $provider,
        public readonly array $options,
        public readonly int $totalSize,
        public readonly float $processingTime
    ) {}
}
