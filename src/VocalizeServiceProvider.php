<?php

declare(strict_types=1);

namespace Droath\Vocalize;

use InvalidArgumentException;
use GuzzleHttp\Client as GuzzleClient;
use Spatie\LaravelPackageTools\Package;
use Droath\Vocalize\Contracts\HttpClient;
use Droath\Vocalize\Http\GuzzleHttpClient;
use Droath\Vocalize\Services\QuotaService;
use Droath\Vocalize\Services\ChunkingService;
use Droath\Vocalize\Providers\DeepgramProvider;
use Droath\Vocalize\Services\TextToSpeechService;
use Droath\Vocalize\Contracts\TextToSpeechProvider;
use Droath\Vocalize\Providers\GoogleCloudTtsProvider;
use Droath\Vocalize\Strategies\TokenChunkingStrategy;
use Spatie\LaravelPackageTools\PackageServiceProvider;
use Droath\Vocalize\Strategies\MarkdownChunkingStrategy;
use Droath\Vocalize\Strategies\SentenceChunkingStrategy;
use Droath\Vocalize\Strategies\CharacterChunkingStrategy;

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

        $this->app->singleton(ChunkingService::class, function ($app) {
            return new ChunkingService([
                'sentence' => new SentenceChunkingStrategy(),
                'markdown' => new MarkdownChunkingStrategy(),
                'token' => new TokenChunkingStrategy(),
                'character' => new CharacterChunkingStrategy(),
            ]);
        });

        $this->app->singleton(QuotaService::class);

        $this->app->bind(TextToSpeechProvider::class, function ($app) {
            $provider = config('vocalize.default', 'deepgram');

            return match ($provider) {
                'deepgram' => $app->make(DeepgramProvider::class),
                'google' => $app->make(GoogleCloudTtsProvider::class),
                default => throw new InvalidArgumentException("Unknown TTS provider: {$provider}"),
            };
        });

        $this->app->singleton(TextToSpeechService::class);
    }
}
