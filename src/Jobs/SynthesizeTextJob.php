<?php

declare(strict_types=1);

namespace Droath\Vocalize\Jobs;

use Exception;
use ValueError;
use Illuminate\Bus\Queueable;
use Droath\Vocalize\Enums\Provider;
use Illuminate\Support\Facades\Log;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Storage;
use Illuminate\Queue\InteractsWithQueue;
use Droath\Vocalize\Events\SynthesisFailed;
use Droath\Vocalize\Events\TextSynthesized;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Droath\Vocalize\Services\TextToSpeechService;

/**
 * Synthesize Text Job
 *
 * Queue job for processing text-to-speech synthesis asynchronously.
 * This job orchestrates the synthesis process and dispatches appropriate
 * events on completion or failure.
 *
 * The job accepts a flexible context array that can contain any metadata
 * (user_id, tenant_id, request_id, feature flags, etc.) which is passed
 * through to events for flexible processing in listeners.
 *
 * The job will:
 * 1. Process text through the TextToSpeechService
 * 2. Track processing time and file sizes
 * 3. Dispatch TextSynthesized event on success with context
 * 4. Dispatch SynthesisFailed event on failure with context
 * 5. Retry up to 3 times on failure
 *
 * @example
 * // With enum (recommended)
 * SynthesizeTextJob::dispatch('Hello world', ['voice' => 'aura-asteria-en'], [], Provider::DEEPGRAM);
 * @example
 * // With string (backward compatible)
 * SynthesizeTextJob::dispatch('Hello world', ['voice' => 'aura-asteria-en'], [], 'deepgram');
 * @example
 * // With user context
 * SynthesizeTextJob::dispatch('Hello world', ['voice' => 'test'], ['user_id' => 1], Provider::DEEPGRAM);
 * @example
 * // With multiple context fields
 * SynthesizeTextJob::dispatch(
 *     'Hello world',
 *     ['voice' => 'test'],
 *     ['user_id' => 1, 'tenant_id' => 5, 'request_id' => 'abc123'],
 *     Provider::GOOGLE
 * );
 */
class SynthesizeTextJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    /**
     * The number of times the job may be attempted
     */
    public int $tries = 3;

    /**
     * The number of seconds the job can run before timing out
     */
    public int $timeout = 120;

    /**
     * Create a new job instance
     *
     * Accepts both Provider enum (recommended) and string values (backward compatible).
     * String values are converted to Provider enum internally for type safety.
     *
     * @param string $text The text to synthesize
     * @param array<string, mixed> $options Synthesis options (voice, model, etc.)
     * @param array<string, mixed> $context Context data to pass to events (user_id, tenant_id, etc.)
     * @param Provider $provider The TTS provider to use (Provider::DEEPGRAM or 'deepgram')
     *
     * @throws ValueError If string provider value is invalid
     *
     * @example
     * // With enum (recommended)
     * new SynthesizeTextJob('Hello world', ['voice' => 'aura-asteria-en'], ['user_id' => 1], Provider::DEEPGRAM);
     * @example
     * // With string (backward compatible)
     * new SynthesizeTextJob('Hello world', ['voice' => 'aura-asteria-en'], ['user_id' => 1], 'deepgram');
     */
    public function __construct(
        public readonly string $text,
        public readonly array $options,
        public readonly array $context,
        public readonly Provider $provider
    ) {
        // Set queue name from config
        $this->onQueue(config('vocalize.queue', 'default'));
    }

    /**
     * Execute the job
     *
     * Processes the text-to-speech synthesis and dispatches appropriate events.
     * On success, dispatches TextSynthesized with all file URLs and context.
     * On failure, dispatches SynthesisFailed with error details and context.
     *
     * @param TextToSpeechService $service The TTS service for synthesis
     *
     * @throws Exception If synthesis fails after all retries
     *
     * @example
     * $job->handle($textToSpeechService);
     */
    public function handle(TextToSpeechService $service): void
    {
        $startTime = microtime(true);

        try {
            $result = $service->provider($this->provider)
                ->synthesize($this->text, $this->options);

            $fileUrls = is_array($result) ? $result : [$result];

            $totalSize = $this->calculateTotalSize($fileUrls);

            $processingTime = microtime(true) - $startTime;

            TextSynthesized::dispatch(
                $this->context,
                $fileUrls,
                $this->provider,
                $this->options,
                $totalSize,
                $processingTime
            );
        } catch (Exception $e) {
            $processingTime = microtime(true) - $startTime;

            SynthesisFailed::dispatch(
                $this->context,
                $this->text,
                $this->provider,
                $e->getMessage(),
                [
                    'exception' => get_class($e),
                    'file' => $e->getFile(),
                    'line' => $e->getLine(),
                    'processing_time' => $processingTime,
                ]
            );

            throw $e;
        }
    }

    /**
     * Handle a job failure
     *
     * Called when the job has exhausted all retry attempts.
     * Logs critical error with full context for debugging.
     *
     * @param Exception $exception The exception that caused the failure
     */
    public function failed(Exception $exception): void
    {
        Log::critical('Text-to-speech synthesis job failed after all retries', [
            'context' => $this->context,
            'provider' => $this->provider->value,
            'provider_name' => $this->provider->getDisplayName(),
            'text_length' => mb_strlen($this->text),
            'error' => $exception->getMessage(),
            'exception' => get_class($exception),
            'file' => $exception->getFile(),
            'line' => $exception->getLine(),
        ]);
    }

    /**
     * Calculate the total size of all generated files
     *
     * Sums up the size of all synthesized audio files from storage.
     *
     * @param array<int, string> $fileUrls Array of file paths
     *
     * @return int Total size in bytes
     */
    private function calculateTotalSize(array $fileUrls): int
    {
        $disk = config('vocalize.storage.disk', 'local');
        $totalSize = 0;

        foreach ($fileUrls as $fileUrl) {
            if (Storage::disk($disk)->exists($fileUrl)) {
                $totalSize += Storage::disk($disk)->size($fileUrl);
            }
        }

        return $totalSize;
    }
}
