<?php

declare(strict_types=1);

namespace Droath\Vocalize\Exceptions;

use Exception;
use Throwable;

/**
 * Storage Quota Exceeded Exception
 *
 * Thrown when a user's storage usage would exceed their configured quota limit.
 * Includes detailed information about current usage, quota limit, and user identification
 * for debugging and user feedback.
 */
class StorageQuotaExceededException extends Exception
{
    /**
     * Create a new StorageQuotaExceededException instance
     *
     * @param int $userId The ID of the user who exceeded the quota
     * @param int $currentUsage The current storage usage in bytes
     * @param int $quotaLimit The maximum allowed storage in bytes
     * @param int $code The exception code (default: 0)
     * @param Throwable|null $previous The previous exception for exception chaining
     */
    public function __construct(
        private readonly int $userId,
        private readonly int $currentUsage,
        private readonly int $quotaLimit,
        int $code = 0,
        ?Throwable $previous = null
    ) {
        $message = sprintf(
            'Storage quota exceeded for user %d. Current usage: %s, Quota limit: %s',
            $userId,
            $this->formatBytes($currentUsage),
            $this->formatBytes($quotaLimit)
        );

        parent::__construct($message, $code, $previous);
    }

    /**
     * Get the user ID
     *
     * @return int The ID of the user who exceeded the quota
     */
    public function getUserId(): int
    {
        return $this->userId;
    }

    /**
     * Get the current storage usage in bytes
     *
     * @return int The current usage in bytes
     */
    public function getCurrentUsage(): int
    {
        return $this->currentUsage;
    }

    /**
     * Get the storage quota limit in bytes
     *
     * @return int The quota limit in bytes
     */
    public function getQuotaLimit(): int
    {
        return $this->quotaLimit;
    }

    /**
     * Format bytes into human-readable format
     *
     * @param int $bytes The number of bytes to format
     *
     * @return string Formatted string (e.g., "10.5 MB")
     */
    private function formatBytes(int $bytes): string
    {
        $units = ['B', 'KB', 'MB', 'GB'];
        $power = $bytes > 0 ? floor(log($bytes, 1024)) : 0;
        $power = min($power, count($units) - 1);

        return sprintf(
            '%.2f %s',
            $bytes / (1024 ** $power),
            $units[(int) $power]
        );
    }
}
