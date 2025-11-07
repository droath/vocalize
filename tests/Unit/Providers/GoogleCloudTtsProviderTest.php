<?php

declare(strict_types=1);

use Droath\Vocalize\Enums\Provider;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Droath\Vocalize\Contracts\Response;
use Illuminate\Support\Facades\Storage;
use Droath\Vocalize\Contracts\HttpClient;
use Droath\Vocalize\Exceptions\ProviderException;
use Droath\Vocalize\Providers\GoogleCloudTtsProvider;

beforeEach(function () {
    // Create a temporary credentials file for testing with a real RSA key
    $this->tempCredentialsPath = sys_get_temp_dir().'/google-credentials-test.json';
    $credentials = [
        'type' => 'service_account',
        'project_id' => 'test-project',
        'private_key_id' => 'test-key-id',
        'private_key' => "-----BEGIN PRIVATE KEY-----\nMIIEvQIBADANBgkqhkiG9w0BAQEFAASCBKcwggSjAgEAAoIBAQDOFSVckfxBFRu5\nXH0eKoPRoP/7IWQlUy0w5wCL30ETZtArAfJQAMw1Md95G970v1mZSNoOGM/W2YER\nv02De/h4P5JqwKAGsJXXWtkgyiTnM2xcxRcqoQr3IcnJc3bWbbj/rx/qmeekalWK\n4U7/isBzkdkIwa1oBa8xekn0yaYZiSokVbZ06V3dQc8pGrx/DUGrUkPsHBsZvyXV\njcCzCT7hfv63owYPDkT1z+H5AXOA8IbtKtjZFLQdgy86xFWFz71EmN9ltB2/ctmD\ncD2LqaMau8JrZ8SfYZfYBFUu3dvpRbCkajBk1L7DTr5Y9nJf1Rdms2GrS1FDPSSM\n5d/Zn7p/AgMBAAECggEAGQXFRxOsuuRKvPuHb6G+5rWzTzVTORr72ju6O8GMX8Q0\nk3xFhURLh0v6c/SX4kTXpr6LR3noxpAbVWHSkhv74/HoH9EqvRU05HSx94LD71S1\nnCAMO49ZSv+NxkmgTNH+zADiEbTFRRfqMhZAZtPcoUu8vAz0NrS1/H56O2A+rEvc\nwnFODfHAd43sXCOZlwrdCLewoTsP+rjtJfp4kIS2YOo1d7crhwJ086JhH8FZKSjW\nv/BLHOXYIBhkZvu/E0DGbbyphtYtcgtAlG3vkm3hGNSnuKI46NX2Gox/wFCMSgpi\naVtOLgiGdo34HIF+euqzpmHvruc7OHhfe9om9zOrvQKBgQD+QzHFofsVocA4h66J\nS9dnQG17+mKjX37kefsWIti2cuJS0PoYypfOo2XvHRvo37bwbjHet6gzbfnQoEdZ\nRlisQzNJhMJeIlgM1kUqZECwy/ePNDD/wDENswi7r0U6qHj4Oas+aAWAY3CrbMOn\nvx5fliHYQYYL94ebfFUR/3Jd9QKBgQDPfap2pZuzyTj7PjmWeZHTzcejnBht8Dyf\nyEpotbEjs2w500386a1MexE2hrFhDHNaiVzFAp8fc3kTNwbuq/t9++ikKaC/yJPK\nUnY9+k7SqSy0oURkW3Qybh68ljgEbuUfoSwNPdICrcWBjyggl2DaCrbzDS96nM8Y\nv7MeyGoaIwKBgA8sZWD87KX61CTLfA/3dbBUuPPoGlDTlxf9a42DoNkqe/UjQXmP\nRYXwXFnrq8m26AzrFpDK9v+ytXDMz9U1DH+jNwFRKeRCOmzxsIj6GJ40Xd6u56mr\nh4HgyEmjCQeaHDX8AwsjXAiwZn3kbLyq/B4KMJTePCikqfQOdGkxjFqtAoGAAS/v\n5MPn0yyIle9yNuk1K2gXB1miTia8whFMU7MOc2zYZrBN1u+jXTerDovQwgRnOJJm\npH3yWSS5AaIj+QOk6cCiQSY31EEaj2LPaGVhRBVRuyrdEFHxpUQ6Csw1P9k+mGK8\ntMqww/Eomygti5oyJK1BBL0Dk4kIKlUWekudR88CgYEA+SAR6MzxwWKjVWfD4SDL\nppEQzulJ/jIJsLwg++melp/CuS8ETPzqA1UGJwKU3qf4r8wv3bYIMEeZ1QtSZXRw\nWatYkbpvlSROpEINZzTIS8tt0VKov50baa+38uuBIBYJLyyeC5+doekYt+Pi3mVk\n3Rmy4mKgILqkZGaXgUgIeGU=\n-----END PRIVATE KEY-----\n",
        'client_email' => 'test@test-project.iam.gserviceaccount.com',
        'client_id' => '123456789',
        'auth_uri' => 'https://accounts.google.com/o/oauth2/auth',
        'token_uri' => 'https://oauth2.googleapis.com/token',
    ];
    file_put_contents($this->tempCredentialsPath, json_encode($credentials));

    // Set up config for tests
    Config::set('vocalize.providers.google.credentials', $this->tempCredentialsPath);
    Config::set('vocalize.cache.voice_list_ttl', 10080); // 7 days in minutes

    // Clear cache before each test
    Cache::flush();

    // Use local disk for tests
    Config::set('vocalize.storage.disk', 'local');

    // Set up fake storage disk
    Storage::fake('local');
});

afterEach(function () {
    // Clean up temporary credentials file
    if (isset($this->tempCredentialsPath) && file_exists($this->tempCredentialsPath)) {
        unlink($this->tempCredentialsPath);
    }
});

test('implements TextToSpeechProvider interface', function () {
    $httpClient = Mockery::mock(HttpClient::class);
    $provider = new GoogleCloudTtsProvider($httpClient);

    expect($provider)->toBeInstanceOf(Droath\Vocalize\Contracts\TextToSpeechProvider::class);
});

test('getName returns Provider::GOOGLE enum', function () {
    $httpClient = Mockery::mock(HttpClient::class);
    $provider = new GoogleCloudTtsProvider($httpClient);

    expect($provider->getName())
        ->toBeInstanceOf(Provider::class)
        ->toBe(Provider::GOOGLE)
        ->and($provider->getName()->value)->toBe('google');
});

test('getCharacterLimit returns 5000', function () {
    $httpClient = Mockery::mock(HttpClient::class);
    $provider = new GoogleCloudTtsProvider($httpClient);

    expect($provider->getCharacterLimit())->toBe(5000);
});

test('synthesize sends POST request to Google Cloud TTS API with correct authentication', function () {
    // Mock OAuth token response
    $tokenResponse = Mockery::mock(Response::class);
    $tokenResponse->shouldReceive('isSuccessful')->andReturn(true);
    $tokenResponse->shouldReceive('getBody')->andReturn(json_encode([
        'access_token' => 'test-access-token',
        'token_type' => 'Bearer',
        'expires_in' => 3600,
    ]));

    // Mock synthesis response
    $synthesisResponse = Mockery::mock(Response::class);
    $synthesisResponse->shouldReceive('isSuccessful')->andReturn(true);
    $synthesisResponse->shouldReceive('getBody')->andReturn(json_encode([
        'audioContent' => base64_encode('binary-audio-data'),
    ]));

    $httpClient = Mockery::mock(HttpClient::class);

    // First call will be to get OAuth token
    $httpClient->shouldReceive('post')
        ->once()
        ->with('https://oauth2.googleapis.com/token', Mockery::any())
        ->andReturn($tokenResponse);

    // Second call will be to synthesize text
    $httpClient->shouldReceive('post')
        ->once()
        ->withArgs(function ($url, $options) {
            return str_contains($url, 'https://texttospeech.googleapis.com/v1/text:synthesize')
                && isset($options['headers']['Authorization'])
                && $options['headers']['Authorization'] === 'Bearer test-access-token'
                && isset($options['json']['input']['text'])
                && $options['json']['input']['text'] === 'Hello world';
        })
        ->andReturn($synthesisResponse);

    $provider = new GoogleCloudTtsProvider($httpClient);
    $result = $provider->synthesize('Hello world', [
        'voice' => 'en-US-Standard-A',
        'languageCode' => 'en-US',
    ]);

    expect($result)->toBeString();
});

test('synthesize throws ProviderException on HTTP failure', function () {
    $httpClient = Mockery::mock(HttpClient::class);
    $httpClient->shouldReceive('post')
        ->once()
        ->andThrow(new ProviderException(
            'HTTP POST request failed',
            'GuzzleHttpClient',
            ['error' => 'Connection timeout']
        ));

    $provider = new GoogleCloudTtsProvider($httpClient);

    expect(fn () => $provider->synthesize('Hello world'))
        ->toThrow(ProviderException::class);
});

test('getVoices caches voice list with correct cache key and TTL', function () {
    // Mock OAuth token response
    $tokenResponse = Mockery::mock(Response::class);
    $tokenResponse->shouldReceive('isSuccessful')->andReturn(true);
    $tokenResponse->shouldReceive('getBody')->andReturn(json_encode([
        'access_token' => 'test-access-token',
        'token_type' => 'Bearer',
        'expires_in' => 3600,
    ]));

    // Mock voices response
    $voicesResponse = Mockery::mock(Response::class);
    $voicesResponse->shouldReceive('isSuccessful')->andReturn(true);
    $voicesResponse->shouldReceive('getBody')->andReturn(json_encode([
        'voices' => [
            ['name' => 'en-US-Standard-A', 'languageCodes' => ['en-US']],
            ['name' => 'en-US-Standard-B', 'languageCodes' => ['en-US']],
        ],
    ]));

    $httpClient = Mockery::mock(HttpClient::class);

    // Should only be called once for OAuth token (cached after first call)
    $httpClient->shouldReceive('post')
        ->once()
        ->with('https://oauth2.googleapis.com/token', Mockery::any())
        ->andReturn($tokenResponse);

    // Should only be called once for voices (cached after first call)
    $httpClient->shouldReceive('get')
        ->once()
        ->andReturn($voicesResponse);

    $provider = new GoogleCloudTtsProvider($httpClient);

    // First call - should hit API
    $voices1 = $provider->getVoices();
    expect($voices1)->toBeArray()
        ->and($voices1)->toHaveCount(2);

    // Second call - should use cache
    $voices2 = $provider->getVoices();
    expect($voices2)->toBe($voices1);

    // Verify cache was set with correct key
    expect(Cache::has('vocalize.voices.google'))->toBeTrue();
});

test('synthesize saves audio file to storage and returns path', function () {
    // Mock OAuth token response
    $tokenResponse = Mockery::mock(Response::class);
    $tokenResponse->shouldReceive('isSuccessful')->andReturn(true);
    $tokenResponse->shouldReceive('getBody')->andReturn(json_encode([
        'access_token' => 'test-access-token',
        'token_type' => 'Bearer',
        'expires_in' => 3600,
    ]));

    // Mock synthesis response
    $synthesisResponse = Mockery::mock(Response::class);
    $synthesisResponse->shouldReceive('isSuccessful')->andReturn(true);
    $synthesisResponse->shouldReceive('getBody')->andReturn(json_encode([
        'audioContent' => base64_encode('binary-audio-data'),
    ]));

    $httpClient = Mockery::mock(HttpClient::class);
    $httpClient->shouldReceive('post')->andReturn($tokenResponse, $synthesisResponse);

    $provider = new GoogleCloudTtsProvider($httpClient);
    $filePath = $provider->synthesize('Hello world');

    expect($filePath)->toBeString()
        ->and(Storage::disk('local')->exists($filePath))->toBeTrue();
});
