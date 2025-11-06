<?php

declare(strict_types=1);

namespace Droath\Vocalize\Services;

use InvalidArgumentException;
use Droath\Vocalize\Jobs\SynthesizeTextJob;
use Droath\Vocalize\Providers\DeepgramProvider;
use Droath\Vocalize\Contracts\TextToSpeechProvider;
use Droath\Vocalize\Providers\GoogleCloudTtsProvider;

/**
 * Text-to-Speech Service
 *
 * Main service for orchestrating text-to-speech synthesis with
 * chunking and provider integration.
 *
 * This service acts as the primary facade for TTS operations, coordinating
 * between text chunking, provider synthesis, and file storage.
 *
 * Supports a fluent interface for configuring synthesis requests:
 * - queue(array $context = []): Enable queued processing with optional context
 * - provider(string $name): Select TTS provider
 *
 * Note: Quota checking is the caller's responsibility. If quota enforcement
 * is needed, call QuotaService::checkQuota() before synthesizing.
 *
 * @example
 * // Basic usage
 * $audioUrl = TextToSpeech::synthesize('Hello world');
 * @example
 * // With manual quota checking
 * $service->checkQuota($userId, $estimatedSize);
 * $audioUrl = TextToSpeech::synthesize('Private content');
 * @example
 * // With queuing and context
 * TextToSpeech::queue(['user_id' => $userId, 'tenant_id' => 5])->synthesize($longText);
 * @example
 * // Chaining multiple options
 * TextToSpeech::provider('google')->queue(['request_id' => 'abc123'])->synthesize($text);
 */
class TextToSpeechService
{
    /**
     * Whether to queue the next synthesis operation
     */
    private bool $queued = false;

    /**
     * Context data to pass to queued jobs
     */
    private array $context = [];

    /**
     * Create a new TextToSpeechService instance
     *
     * @param TextToSpeechProvider $provider The TTS provider for synthesis
     * @param ChunkingService $chunkingService Service for text chunking
     * @param QuotaService $quotaService Service for quota enforcement (available via checkQuota method)
     */
    public function __construct(
        private TextToSpeechProvider $provider,
        private readonly ChunkingService $chunkingService,
        private readonly QuotaService $quotaService
    ) {}

    /**
     * Enable queued processing for the next synthesis operation
     *
     * Queues the synthesis job for asynchronous processing. This is recommended
     * for long text that may take time to process. Listen for TextSynthesized
     * event to be notified when synthesis completes.
     *
     * The context array allows passing arbitrary metadata through to the job
     * and events, enabling flexible tracking and processing logic. Common use
     * cases include user_id, tenant_id, request_id, or feature flags.
     *
     * @param array<string, mixed> $context Optional context data to pass to job and events
     *
     * @return self Returns service instance for method chaining
     *
     * @example
     * // Basic queuing without context
     * TextToSpeech::queue()->synthesize($longText);
     * @example
     * // With user context
     * TextToSpeech::queue(['user_id' => 1])->synthesize($text);
     * @example
     * // With multiple context fields for tracking
     * TextToSpeech::queue([
     *     'user_id' => 1,
     *     'tenant_id' => 5,
     *     'request_id' => 'abc123',
     *     'feature_flag' => 'premium_voice'
     * ])->synthesize($text);
     */
    public function queue(array $context = []): self
    {
        $this->queued = true;
        $this->context = $context;

        return $this;
    }

    /**
     * Synthesize text to speech
     *
     * Orchestrates the TTS workflow:
     * 1. Chunks text if it exceeds provider limits
     * 2. Processes each chunk through the provider (sync or async)
     * 3. Stores files and returns their paths (or dispatches a job)
     *
     * IMPORTANT: This method does NOT check quota. If quota enforcement is needed,
     * the caller must explicitly call checkQuota() before synthesizing.
     *
     * After synthesis, the internal state is automatically reset to prevent leakage
     * between calls.
     *
     * @param string $text The text to synthesize
     * @param array<string, mixed> $options Additional synthesis options (voice, model, etc.)
     *
     * @return string|array|null Single URL for one chunk, array for multiple chunks, null if queued
     *
     * @throws \Droath\Vocalize\Exceptions\ProviderException If synthesis fails
     *
     * @example
     * // Synchronous processing (single chunk)
     * $audioUrl = $service->synthesize('Hello world');
     * // Returns: 'tts/1/2024-01-01/abc123.mp3'
     * @example
     * // Synchronous processing (multiple chunks)
     * $audioUrls = $service->synthesize($longText);
     * // Returns: ['tts/1/2024-01-01/abc123.mp3', 'tts/1/2024-01-01/def456.mp3']
     * @example
     * // Asynchronous processing via queue
     * $service->queue()->synthesize($longText);
     * // Returns: null (job dispatched, listen for TextSynthesized event)
     */
    public function synthesize(string $text, array $options = []): string|array|null
    {
        try {
            if ($this->queued) {
                SynthesizeTextJob::dispatch(
                    $text,
                    $options,
                    $this->context,
                    $this->provider->getName()
                );

                return null;
            }
            $filePaths = [];

            foreach ($this->prepareTextChunks($text) as $chunk) {
                $filePath = $this->provider->synthesize($chunk, $options);
                $filePaths[] = $filePath;
            }

            return count($filePaths) === 1 ? reset($filePaths) : $filePaths;
        } finally {
            $this->resetState();
        }
    }

    /**
     * Get available voices from the current provider
     *
     * Delegates to the current provider's voice list. Results are typically
     * cached by the provider for performance.
     *
     * @return array<int, array<string, mixed>> List of available voices
     *
     * @throws \Droath\Vocalize\Exceptions\ProviderException If fetching voices fails
     *
     * @example
     * $voices = $service->voices();
     * // Returns: [
     * //     ['name' => 'aura-asteria-en', 'language' => 'en'],
     * //     ['name' => 'aura-luna-en', 'language' => 'en'],
     * // ]
     */
    public function voices(): array
    {
        return $this->provider->getVoices();
    }

    /**
     * Check storage quota for a user
     *
     * Validates that the user hasn't exceeded their storage quota and that
     * a new synthesis operation of the estimated size would be allowed.
     *
     * This is a convenience method that delegates to the QuotaService.
     * Developers who need quota enforcement should call this method
     * explicitly before calling synthesize().
     *
     * @param int $userId The user ID to check
     * @param int $estimatedSize Estimated size in bytes
     *
     * @throws \Droath\Vocalize\Exceptions\StorageQuotaExceededException If quota exceeded
     *
     * @example
     * // Manual quota checking before synthesis
     * $service->checkQuota($userId, 1024 * 1024); // Check if user can add 1MB
     * $service->synthesize('Some text');
     */
    public function checkQuota(int $userId, int $estimatedSize): void
    {
        $this->quotaService->checkQuota($userId, $estimatedSize);
    }

    /**
     * Switch to a different TTS provider
     *
     * Allows runtime provider selection for flexibility. This enables the
     * facade to chain provider switching with synthesis calls.
     *
     * @param string $name Provider name (deepgram, google)
     *
     * @return self Returns the service instance for method chaining
     *
     * @throws InvalidArgumentException If the provider name is unknown
     *
     * @example
     * TextToSpeech::provider('google')->synthesize('Hello');
     */
    public function provider(string $name): self
    {
        $this->provider = match ($name) {
            'deepgram' => app(DeepgramProvider::class),
            'google' => app(GoogleCloudTtsProvider::class),
            default => throw new InvalidArgumentException("Unknown TTS provider: $name"),
        };

        return $this;
    }

    /**
     * Prepare text chunks based on provider character limits
     *
     * @param string $text The text to chunk
     *
     * @return array<int, string> Array of text chunks
     */
    protected function prepareTextChunks(string $text): array
    {
        $characterLimit = $this->provider->getCharacterLimit();
        $textLength = mb_strlen($text);

        if ($textLength <= $characterLimit) {
            return [$text];
        }

        return $this->chunkingService->chunkText($text, $characterLimit);
    }

    /**
     * Reset internal state after synthesis
     *
     * Clears all fluent interface states to prevent leakage between calls.
     * This is called automatically after each synthesis operation.
     */
    private function resetState(): void
    {
        $this->queued = false;
        $this->context = [];
    }
}
