<?php

declare(strict_types=1);

namespace Droath\Vocalize;

use GuzzleHttp\Client as GuzzleClient;
use Spatie\LaravelPackageTools\Package;
use Droath\Vocalize\Contracts\HttpClient;
use Droath\Vocalize\Http\GuzzleHttpClient;
use Droath\Vocalize\Services\QuotaService;
use Droath\Vocalize\Services\ConfigService;
use Droath\Vocalize\Services\ChunkingService;
use Droath\Vocalize\Services\TextToSpeechService;
use Droath\Vocalize\Strategies\TokenChunkingStrategy;
use Spatie\LaravelPackageTools\PackageServiceProvider;
use Droath\Vocalize\Strategies\MarkdownChunkingStrategy;
use Droath\Vocalize\Strategies\SentenceChunkingStrategy;
use Droath\Vocalize\Strategies\CharacterChunkingStrategy;

/**
 * Vocalize Service Provider
 *
 * Registers all package services, providers, and dependencies in the Laravel
 * service container. This provider handles the bootstrapping of the Vocalize
 * TTS package.
 *
 * Registered Services:
 * - HttpClient: HTTP client abstraction (Guzzle implementation)
 * - ConfigService: Configuration access with type-safe return values
 * - ChunkingService: Text chunking orchestration with multiple strategies
 * - QuotaService: Storage quota management
 * - TextToSpeechProvider: TTS provider based on configuration (Deepgram or Google)
 * - TextToSpeechService: Main TTS orchestration service
 *
 * The TTS provider is resolved from configuration, converting string values to
 * Provider enum for type-safe provider identification.
 *
 * @example
 * // Config value is converted to enum internally
 * // config/vocalize.php: 'default' => 'deepgram'
 * // Resolves to: Provider::DEEPGRAM
 */
class VocalizeServiceProvider extends PackageServiceProvider
{
    /**
     * Configure the package
     */
    public function configurePackage(Package $package): void
    {
        $package
            ->name('vocalize')
            ->hasConfigFile();
    }

    /**
     * Register package services
     */
    public function packageRegistered(): void
    {
        $this->app->bind(HttpClient::class, function ($app) {
            return new GuzzleHttpClient(new GuzzleClient());
        });

        $this->app->singleton(ConfigService::class);
        $this->app->singleton(QuotaService::class);

        $this->app->singleton(ChunkingService::class, function ($app) {
            return new ChunkingService([
                'token' => new TokenChunkingStrategy(),
                'sentence' => new SentenceChunkingStrategy(),
                'markdown' => new MarkdownChunkingStrategy(),
                'character' => new CharacterChunkingStrategy(),
            ]);
        });

        $this->app->singleton(TextToSpeechService::class);
    }
}
