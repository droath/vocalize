<?php

declare(strict_types=1);

use GuzzleHttp\Client as GuzzleClient;
use Droath\Vocalize\Contracts\Response;
use Droath\Vocalize\Http\GuzzleResponse;
use Droath\Vocalize\Http\GuzzleHttpClient;
use GuzzleHttp\Psr7\Response as PsrResponse;

test('HTTP client can make POST request with options', function () {
    $mockGuzzle = Mockery::mock(GuzzleClient::class);
    $mockGuzzle->shouldReceive('post')
        ->once()
        ->with('https://api.example.com/endpoint', [
            'json' => ['key' => 'value'],
            'headers' => ['Authorization' => 'Bearer token'],
        ])
        ->andReturn(new PsrResponse(200, [], 'success'));

    $httpClient = new GuzzleHttpClient($mockGuzzle);
    $response = $httpClient->post('https://api.example.com/endpoint', [
        'json' => ['key' => 'value'],
        'headers' => ['Authorization' => 'Bearer token'],
    ]);

    expect($response)->toBeInstanceOf(Response::class)
        ->and($response->getStatusCode())->toBe(200)
        ->and($response->getBody())->toBe('success')
        ->and($response->isSuccessful())->toBeTrue();
});

test('HTTP client can make GET request with options', function () {
    $mockGuzzle = Mockery::mock(GuzzleClient::class);
    $mockGuzzle->shouldReceive('get')
        ->once()
        ->with('https://api.example.com/resource', [
            'query' => ['param' => 'value'],
            'headers' => ['Accept' => 'application/json'],
        ])
        ->andReturn(new PsrResponse(200, [], '{"data":"test"}'));

    $httpClient = new GuzzleHttpClient($mockGuzzle);
    $response = $httpClient->get('https://api.example.com/resource', [
        'query' => ['param' => 'value'],
        'headers' => ['Accept' => 'application/json'],
    ]);

    expect($response)->toBeInstanceOf(Response::class)
        ->and($response->getStatusCode())->toBe(200)
        ->and($response->getBody())->toBe('{"data":"test"}')
        ->and($response->isSuccessful())->toBeTrue();
});

test('response getStatusCode returns correct status', function () {
    $psrResponse = new PsrResponse(201, [], 'created');
    $response = new GuzzleResponse($psrResponse);

    expect($response->getStatusCode())->toBe(201);
});

test('response getBody returns response body as string', function () {
    $psrResponse = new PsrResponse(200, [], 'response body content');
    $response = new GuzzleResponse($psrResponse);

    expect($response->getBody())->toBe('response body content');
});

test('response isSuccessful returns true for 2xx status codes', function () {
    $responses = [
        new GuzzleResponse(new PsrResponse(200, [], 'ok')),
        new GuzzleResponse(new PsrResponse(201, [], 'created')),
        new GuzzleResponse(new PsrResponse(204, [], '')),
    ];

    foreach ($responses as $response) {
        expect($response->isSuccessful())->toBeTrue();
    }
});

test('response isSuccessful returns false for non-2xx status codes', function () {
    $responses = [
        new GuzzleResponse(new PsrResponse(400, [], 'bad request')),
        new GuzzleResponse(new PsrResponse(404, [], 'not found')),
        new GuzzleResponse(new PsrResponse(500, [], 'error')),
    ];

    foreach ($responses as $response) {
        expect($response->isSuccessful())->toBeFalse();
    }
});
