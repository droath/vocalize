<?php

declare(strict_types=1);

namespace Droath\Vocalize\Http;

use GuzzleHttp\Client as GuzzleClient;
use Droath\Vocalize\Contracts\Response;
use Droath\Vocalize\Contracts\HttpClient;
use GuzzleHttp\Exception\GuzzleException;
use Droath\Vocalize\Exceptions\ProviderException;

/**
 * Guzzle HTTP Client Implementation
 *
 * Implements the HttpClient contract using the Guzzle HTTP library.
 * Wraps Guzzle responses in a custom Response implementation and
 * handles exceptions, converting them to ProviderException.
 */
class GuzzleHttpClient implements HttpClient
{
    /**
     * Create a new GuzzleHttpClient instance
     *
     * @param GuzzleClient $client The Guzzle HTTP client
     */
    public function __construct(
        private readonly GuzzleClient $client
    ) {}

    /**
     * Send a POST request to the specified URL
     *
     * @param string $url The URL to send the POST request to
     * @param array<string, mixed> $options Request options (headers, body, json, etc.)
     *
     * @return Response The HTTP response
     *
     * @throws ProviderException If the request fails
     */
    public function post(string $url, array $options = []): Response
    {
        try {
            $response = $this->client->post($url, $options);

            return new GuzzleResponse($response);
        } catch (GuzzleException $e) {
            throw new ProviderException(
                message: 'HTTP POST request failed: '.$e->getMessage(),
                provider: 'GuzzleHttpClient',
                context: [
                    'url' => $url,
                    'options' => $options,
                    'error' => $e->getMessage(),
                ],
                code: $e->getCode(),
                previous: $e
            );
        }
    }

    /**
     * Send a GET request to the specified URL
     *
     * @param string $url The URL to send the GET request to
     * @param array<string, mixed> $options Request options (headers, query parameters, etc.)
     *
     * @return Response The HTTP response
     *
     * @throws ProviderException If the request fails
     */
    public function get(string $url, array $options = []): Response
    {
        try {
            $response = $this->client->get($url, $options);

            return new GuzzleResponse($response);
        } catch (GuzzleException $e) {
            throw new ProviderException(
                message: 'HTTP GET request failed: '.$e->getMessage(),
                provider: 'GuzzleHttpClient',
                context: [
                    'url' => $url,
                    'options' => $options,
                    'error' => $e->getMessage(),
                ],
                code: $e->getCode(),
                previous: $e
            );
        }
    }
}
