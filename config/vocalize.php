<?php

declare(strict_types=1);

return [
    /*
    |--------------------------------------------------------------------------
    | Default Text-to-Speech Provider
    |--------------------------------------------------------------------------
    |
    | This option controls the default TTS provider that will be used for
    | synthesizing text. You can set this to any of the supported providers.
    |
    | Internally, string values are converted to the Provider enum for type-safe
    | provider identification. The package uses Provider::DEEPGRAM and
    | Provider::GOOGLE enum cases for provider selection.
    |
    | Supported values: "deepgram", "google"
    |
    */
    'default' => env('VOCALIZE_PROVIDER', 'deepgram'),

    /*
    |--------------------------------------------------------------------------
    | Text-to-Speech Provider Configurations
    |--------------------------------------------------------------------------
    |
    | Here you may configure each TTS provider supported by the package.
    | Each provider has its own specific settings including API credentials,
    | character limits, and endpoints.
    |
    */
    'providers' => [
        'deepgram' => [
            'key' => env('DEEPGRAM_API_KEY'),
            'character_limit' => 2000,
            'endpoint' => 'https://api.deepgram.com/v1/speak',
        ],

        'google' => [
            'credentials' => env('GOOGLE_APPLICATION_CREDENTIALS'),
            'character_limit' => 5000,
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Text Chunking Strategy
    |--------------------------------------------------------------------------
    |
    | This option determines how text is split when it exceeds the provider's
    | character limit. Available strategies include sentence-based, markdown-
    | aware, token-based, and character-based chunking.
    | Supported: "sentence", "markdown", "token", "character"
    |
    */
    'chunking_strategy' => env('VOCALIZE_CHUNKING_STRATEGY', 'sentence'),

    /*
    |--------------------------------------------------------------------------
    | Token Limit for Token-Based Chunking
    |--------------------------------------------------------------------------
    |
    | When using token-based chunking strategy, this option defines the maximum
    | number of tokens per chunk. This provides more precise control over
    | chunk sizes for API limits.
    |
    */
    'token_limit' => env('VOCALIZE_TOKEN_LIMIT', 1000),

    /*
    |--------------------------------------------------------------------------
    | Storage Configuration
    |--------------------------------------------------------------------------
    |
    | Configure where synthesized audio files will be stored, the path within
    | the disk, and the storage quota limit per user in megabytes.
    |
    */
    'storage' => [
        'path' => env('VOCALIZE_STORAGE_PATH', 'tts'),
        'disk' => env('VOCALIZE_STORAGE_DISK', 'public'),
        'quota_mb' => env('VOCALIZE_STORAGE_QUOTA_MB', 1000),
    ],

    /*
    |--------------------------------------------------------------------------
    | Cache Configuration
    |--------------------------------------------------------------------------
    |
    | Configure caching behavior for the package. Voice list TTL determines
    | how long provider voice lists are cached (in minutes).
    | Default: 7 days (10080 minutes)
    |
    */
    'cache' => [
        'voice_list_ttl' => env('VOCALIZE_CACHE_TTL', 60 * 24 * 7),
    ],

    /*
    |--------------------------------------------------------------------------
    | Queue Configuration
    |--------------------------------------------------------------------------
    |
    | The queue connection that should be used when queuing text-to-speech
    | synthesis jobs. This allows you to process synthesis asynchronously.
    |
    */
    'queue' => env('VOCALIZE_QUEUE', 'default'),

    /*
    |--------------------------------------------------------------------------
    | User Model Configuration
    |--------------------------------------------------------------------------
    |
    | Specify the fully-qualified class name of your User model. This is used
    | for quota tracking and associating synthesized audio with users.
    |
    */
    'user_model' => env('VOCALIZE_USER_MODEL', App\Models\User::class),
];
