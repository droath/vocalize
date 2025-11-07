<?php

declare(strict_types=1);

arch('it will not use debugging functions')
    ->expect(['dd', 'dump', 'ray'])
    ->each->not->toBeUsed();

arch('providers implement TextToSpeechProvider interface')
    ->expect('Droath\Vocalize\Providers')
    ->toImplement('Droath\Vocalize\Contracts\TextToSpeechProvider');

arch('strategies implement ChunkingStrategy interface')
    ->expect('Droath\Vocalize\Strategies')
    ->toImplement('Droath\Vocalize\Contracts\ChunkingStrategy');

arch('contracts should not have dependencies on implementation classes')
    ->expect('Droath\Vocalize\Contracts')
    ->not->toUse([
        'Droath\Vocalize\Providers',
        'Droath\Vocalize\Services',
        'Droath\Vocalize\Strategies',
    ]);

arch('classes and interfaces follow PSR-4 namespace structure')
    ->expect('Droath\Vocalize')
    ->toBeClasses()
    ->ignoring('Droath\Vocalize\Contracts\Response')
    ->ignoring('Droath\Vocalize\Contracts\HttpClient')
    ->ignoring('Droath\Vocalize\Contracts\TextToSpeechProvider')
    ->ignoring('Droath\Vocalize\Contracts\ChunkingStrategy')
    ->ignoring('Droath\Vocalize\Enums\Provider');

arch('exceptions extend base Exception class')
    ->expect('Droath\Vocalize\Exceptions')
    ->toExtend(Exception::class);

arch('all PHP files have strict types declaration')
    ->expect('Droath\Vocalize')
    ->toUseStrictTypes();

arch('jobs implement ShouldQueue interface')
    ->expect('Droath\Vocalize\Jobs')
    ->toImplement('Illuminate\Contracts\Queue\ShouldQueue');

arch('providers should not depend on services')
    ->expect('Droath\Vocalize\Providers')
    ->not->toUse('Droath\Vocalize\Services');

arch('strategies should not depend on services or providers')
    ->expect('Droath\Vocalize\Strategies')
    ->not->toUse([
        'Droath\Vocalize\Services',
        'Droath\Vocalize\Providers',
    ]);
