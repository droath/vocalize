<?php

declare(strict_types=1);

use Droath\Vocalize\Enums\Provider;
use Droath\Vocalize\Facades\Vocalize;
use Droath\Vocalize\Contracts\Response;
use Illuminate\Support\Facades\Storage;
use Droath\Vocalize\Contracts\HttpClient;
use Droath\Vocalize\Exceptions\ProviderException;

describe('Error Recovery Workflow', function () {
    beforeEach(function () {
        Config::set('vocalize.storage.disk', 'local');
        Storage::fake('local');

        // Mock HTTP client
        $this->mockHttpClient = Mockery::mock(HttpClient::class);
        app()->instance(HttpClient::class, $this->mockHttpClient);
    });

    afterEach(function () {
        Mockery::close();
    });

    test('handles provider API errors gracefully', function () {
        // Arrange: Mock failed response
        $mockResponse = Mockery::mock(Response::class);
        $mockResponse->shouldReceive('isSuccessful')->andReturn(false);
        $mockResponse->shouldReceive('getStatusCode')->andReturn(500);
        $mockResponse->shouldReceive('getBody')->andReturn('Internal Server Error');

        $this->mockHttpClient
            ->shouldReceive('post')
            ->once()
            ->andReturn($mockResponse);

        // Act & Assert: Should throw ProviderException with explicit provider
        expect(fn () => Vocalize::provider(Provider::DEEPGRAM)->synthesize('Test'))
            ->toThrow(ProviderException::class);

        // Verify no files were created or minimal files exist
        $allFiles = Storage::disk('local')->allFiles('tts');
        expect(count($allFiles))->toBeLessThanOrEqual(1);
    });

    test('handles network failures with proper exception', function () {
        // Arrange: Mock HTTP client to throw exception
        $this->mockHttpClient
            ->shouldReceive('post')
            ->once()
            ->andThrow(new Exception('Connection timeout'));

        // Act & Assert: Exception should be caught and wrapped with explicit provider
        expect(fn () => Vocalize::provider(Provider::DEEPGRAM)->synthesize('Test'))
            ->toThrow(Exception::class);
    });

    test('handles 413 character limit error from provider', function () {
        // Arrange: Mock 413 response (character limit exceeded)
        $mockResponse = Mockery::mock(Response::class);
        $mockResponse->shouldReceive('isSuccessful')->andReturn(false);
        $mockResponse->shouldReceive('getStatusCode')->andReturn(413);
        $mockResponse->shouldReceive('getBody')->andReturn('Payload Too Large');

        $this->mockHttpClient
            ->shouldReceive('post')
            ->once()
            ->andReturn($mockResponse);

        // Act & Assert: Should throw ProviderException with character limit message
        try {
            Vocalize::provider(Provider::DEEPGRAM)->synthesize(str_repeat('x', 3000));
            $this->fail('Expected ProviderException');
        } catch (ProviderException $e) {
            expect($e->getMessage())->toContain('Character limit exceeded');
        }
    });

    test('handles invalid provider configuration gracefully', function () {
        // Act & Assert: Invalid provider name should throw TypeError (provider method requires Provider enum)
        expect(fn () => Vocalize::provider('invalid-provider')->synthesize('Test'))
            ->toThrow(TypeError::class);
    });
})->group('integration', 'error-handling');
