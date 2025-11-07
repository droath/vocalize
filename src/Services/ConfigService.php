<?php

declare(strict_types=1);

namespace Droath\Vocalize\Services;

use ValueError;
use Droath\Vocalize\Enums\Provider;

/**
 * Configuration Service
 *
 * Centralizes access to package configuration with type-safe return values.
 * Provides helper methods for retrieving and converting configuration values
 * to their appropriate types (e.g., string to enum).
 *
 * This service acts as a bridge between Laravel's configuration system and
 * the package's domain logic, ensuring consistent configuration access patterns.
 */
class ConfigService
{
    /**
     * Get the default TTS provider from configuration
     *
     * Retrieves the configured default provider and converts it from a string
     * to the Provider enum for type-safe provider identification.
     *
     * @return Provider The default provider enum
     *
     * @throws ValueError If the configured provider string is invalid
     *
     * @example
     * $provider = $configService->getDefaultProvider();
     * // Returns: Provider::DEEPGRAM (if config is 'deepgram')
     */
    public function getDefaultProvider(): Provider
    {
        $defaultProvider = config('vocalize.default', 'deepgram');

        return Provider::from($defaultProvider);
    }

    /**
     * Get the chunking strategy from configuration
     *
     * @return string The chunking strategy name
     */
    public function getChunkingStrategy(): string
    {
        return config('vocalize.chunking_strategy', 'sentence');
    }

    /**
     * Get the storage disk from configuration
     *
     * @return string The storage disk name
     */
    public function getStorageDisk(): string
    {
        return config('vocalize.storage.disk', 'local');
    }

    /**
     * Get the storage path from configuration
     *
     * @return string The storage path
     */
    public function getStoragePath(): string
    {
        return config('vocalize.storage.path', 'tts');
    }

    /**
     * Get the storage quota in megabytes from configuration
     *
     * @return int The storage quota in MB
     */
    public function getStorageQuotaMb(): int
    {
        return (int) config('vocalize.storage.quota_mb', 1000);
    }

    /**
     * Get the queue name from configuration
     *
     * @return string The queue name
     */
    public function getQueueName(): string
    {
        return config('vocalize.queue', 'default');
    }

    /**
     * Get the voice list cache TTL from configuration
     *
     * @return int The cache TTL in minutes
     */
    public function getVoiceListCacheTtl(): int
    {
        return (int) config('vocalize.cache.voice_list_ttl', 60 * 24 * 7);
    }
}
