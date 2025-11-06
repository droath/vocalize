<?php

declare(strict_types=1);

namespace Droath\Vocalize\Http;

use Droath\Vocalize\Contracts\Response;
use Psr\Http\Message\ResponseInterface;

/**
 * Guzzle Response Wrapper
 *
 * Wraps a Guzzle PSR-7 response to implement the Response contract.
 * This adapter allows the package to work with Guzzle while maintaining
 * independence from the HTTP client implementation.
 */
class GuzzleResponse implements Response
{
    /**
     * Create a new GuzzleResponse instance
     *
     * @param ResponseInterface $response The PSR-7 response to wrap
     */
    public function __construct(
        private readonly ResponseInterface $response
    ) {}

    /**
     * Get the HTTP status code of the response
     *
     * @return int The HTTP status code
     */
    public function getStatusCode(): int
    {
        return $this->response->getStatusCode();
    }

    /**
     * Get the response body as a string
     *
     * @return string The response body content
     */
    public function getBody(): string
    {
        return (string) $this->response->getBody();
    }

    /**
     * Check if the response indicates a successful request
     *
     * A response is considered successful if the status code is in the 2xx range.
     *
     * @return bool True if status code is between 200-299, false otherwise
     */
    public function isSuccessful(): bool
    {
        $statusCode = $this->getStatusCode();

        return $statusCode >= 200 && $statusCode < 300;
    }
}
