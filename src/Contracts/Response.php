<?php

declare(strict_types=1);

namespace Droath\Vocalize\Contracts;

/**
 * HTTP Response Contract
 *
 * Defines the interface for HTTP responses returned by the HttpClient.
 * Provides a unified way to access response data regardless of the underlying HTTP client.
 */
interface Response
{
    /**
     * Get the HTTP status code of the response
     *
     * @return int The HTTP status code (e.g., 200, 404, 500)
     *
     * @example
     * $statusCode = $response->getStatusCode(); // 200
     */
    public function getStatusCode(): int;

    /**
     * Get the response body as a string
     *
     * @return string The response body content
     *
     * @example
     * $body = $response->getBody(); // '{"data":"value"}'
     */
    public function getBody(): string;

    /**
     * Check if the response indicates a successful request
     *
     * A successful response is defined as having a 2xx status code.
     *
     * @return bool True if status code is in the 2xx range, false otherwise
     *
     * @example
     * if ($response->isSuccessful()) {
     *     // Process successful response
     * }
     */
    public function isSuccessful(): bool;
}
