<?php

declare(strict_types=1);

namespace Droath\Vocalize\Exceptions;

use Exception;
use Throwable;

/**
 * Provider Exception
 *
 * Thrown when a TTS provider encounters an error during API communication.
 * Includes context information for debugging.
 */
class ProviderException extends Exception
{
    /**
     * Create a new ProviderException instance
     *
     * @param string $message The exception message
     * @param string $provider The name of the provider that encountered the error
     * @param array<string, mixed> $context Additional context information for debugging
     * @param int $code The exception code (default: 0)
     * @param Throwable|null $previous The previous exception for exception chaining
     */
    public function __construct(
        string $message,
        private readonly string $provider = '',
        private readonly array $context = [],
        int $code = 0,
        ?Throwable $previous = null
    ) {
        parent::__construct($message, $code, $previous);
    }

    /**
     * Get the provider name
     *
     * @return string The name of the provider
     */
    public function getProvider(): string
    {
        return $this->provider;
    }

    /**
     * Get the context information
     *
     * @return array<string, mixed> The context data
     */
    public function getContext(): array
    {
        return $this->context;
    }
}
