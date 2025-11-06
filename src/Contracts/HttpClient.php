<?php

declare(strict_types=1);

namespace Droath\Vocalize\Contracts;

/**
 * HTTP Client Contract
 *
 * Defines the interface for making HTTP requests to external APIs.
 * This abstraction allows for testability and flexibility in HTTP client implementation.
 */
interface HttpClient
{
    /**
     * Send a POST request to the specified URL
     *
     * @param string $url The URL to send the POST request to
     * @param array<string, mixed> $options Request options (headers, body, json, etc.)
     *
     * @return Response The HTTP response
     *
     * @throws \Droath\Vocalize\Exceptions\ProviderException If the request fails
     *
     * @example
     * $response = $client->post('https://api.example.com/endpoint', [
     *     'json' => ['key' => 'value'],
     *     'headers' => ['Authorization' => 'Bearer token']
     * ]);
     */
    public function post(string $url, array $options = []): Response;

    /**
     * Send a GET request to the specified URL
     *
     * @param string $url The URL to send the GET request to
     * @param array<string, mixed> $options Request options (headers, query parameters, etc.)
     *
     * @return Response The HTTP response
     *
     * @throws \Droath\Vocalize\Exceptions\ProviderException If the request fails
     *
     * @example
     * $response = $client->get('https://api.example.com/resource', [
     *     'query' => ['param' => 'value'],
     *     'headers' => ['Accept' => 'application/json']
     * ]);
     */
    public function get(string $url, array $options = []): Response;
}
