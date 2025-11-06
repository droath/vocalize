<?php

declare(strict_types=1);

namespace Droath\Vocalize\Services;

use Illuminate\Support\Facades\Storage;
use Droath\Vocalize\Exceptions\StorageQuotaExceededException;

/**
 * Quota Service
 *
 * Manages storage quota enforcement by calculating user storage usage and
 * validating that new synthesis operations won't exceed configured limits.
 *
 * This service prevents users from exceeding their allocated storage quotas
 * by checking usage before allowing text-to-speech synthesis operations.
 */
class QuotaService
{
    /**
     * Check if a user can synthesize text without exceeding their storage quota
     *
     * Calculates the user's current storage usage and validates that adding
     * the estimated size of a new synthesis operation won't exceed the
     * configured quota limit.
     *
     * @param int $userId The user ID to check quota for
     * @param int $estimatedSize The estimated size in bytes of the new synthesis
     *
     * @throws StorageQuotaExceededException If the operation would exceed the quota
     *
     * @example
     * $service = new QuotaService();
     * $service->checkQuota(1, 1024 * 1024); // Check if user 1 can add 1MB
     */
    public function checkQuota(int $userId, int $estimatedSize): void
    {
        $currentUsage = $this->calculateUsage($userId);
        $quotaLimitMb = config('vocalize.storage.quota_mb', 1000);
        $quotaLimitBytes = $quotaLimitMb * 1024 * 1024;

        if (($currentUsage + $estimatedSize) > $quotaLimitBytes) {
            throw new StorageQuotaExceededException(
                $userId,
                $currentUsage,
                $quotaLimitBytes
            );
        }
    }

    /**
     * Calculate the total storage usage for a user
     *
     * Scans the user's TTS directory and sums up the size of all stored files.
     * Uses the configured disk and path from the vocalize configuration.
     *
     * @param int $userId The user ID to calculate usage for
     *
     * @return int The total storage usage in bytes
     *
     * @example
     * $service = new QuotaService();
     * $usage = $service->calculateUsage(1); // Returns total bytes used by user 1
     */
    public function calculateUsage(int $userId): int
    {
        $disk = config('vocalize.storage.disk', 'local');
        $basePath = config('vocalize.storage.path', 'tts');
        $userPath = "{$basePath}/{$userId}";

        $storage = Storage::disk($disk);

        if (! $storage->exists($userPath)) {
            return 0;
        }

        $files = $storage->allFiles($userPath);

        $totalSize = 0;
        foreach ($files as $file) {
            $totalSize += $storage->size($file);
        }

        return $totalSize;
    }

    /**
     * Generate a storage path for a user's synthesized audio file
     *
     * Creates an organized directory structure: tts/{user_id}/{date}/{unique_filename}
     * The date-based organization helps with file management and cleanup operations.
     *
     * @param int $userId The user ID
     * @param string $extension The file extension (e.g., 'mp3')
     *
     * @return string The full storage path for the file
     *
     * @example
     * $service = new QuotaService();
     * $path = $service->generateStoragePath(1, 'mp3');
     * // Returns: "tts/1/2024-01-15/abc123def456.mp3"
     */
    public function generateStoragePath(int $userId, string $extension = 'mp3'): string
    {
        $basePath = config('vocalize.storage.path', 'tts');
        $date = date('Y-m-d');
        $uniqueId = uniqid('', true);
        $filename = "{$uniqueId}.{$extension}";

        return "{$basePath}/{$userId}/{$date}/{$filename}";
    }
}
