<?php

declare(strict_types=1);

use Droath\Vocalize\Enums\Provider;

test('enum has DEEPGRAM case', function () {
    expect(Provider::DEEPGRAM)->toBeInstanceOf(Provider::class)
        ->and(Provider::DEEPGRAM->value)->toBe('deepgram');
});

test('enum has GOOGLE case', function () {
    expect(Provider::GOOGLE)->toBeInstanceOf(Provider::class)
        ->and(Provider::GOOGLE->value)->toBe('google');
});

test('enum can be created from string value', function () {
    expect(Provider::from('deepgram'))->toBe(Provider::DEEPGRAM)
        ->and(Provider::from('google'))->toBe(Provider::GOOGLE);
});

test('enum tryFrom returns null for invalid string', function () {
    expect(Provider::tryFrom('invalid'))->toBeNull()
        ->and(Provider::tryFrom('aws'))->toBeNull();
});

test('enum from throws exception for invalid string', function () {
    Provider::from('invalid');
})->throws(ValueError::class);

test('enum can be serialized to string', function () {
    expect(Provider::DEEPGRAM->value)->toBe('deepgram')
        ->and(Provider::GOOGLE->value)->toBe('google');
});

test('enum getDisplayName returns proper names', function () {
    expect(Provider::DEEPGRAM->getDisplayName())->toBe('Deepgram')
        ->and(Provider::GOOGLE->getDisplayName())->toBe('Google Cloud TTS');
});

test('enum cases method returns all providers', function () {
    $cases = Provider::cases();

    expect($cases)->toHaveCount(2)
        ->and($cases[0])->toBe(Provider::DEEPGRAM)
        ->and($cases[1])->toBe(Provider::GOOGLE);
});

test('enum can be used in match expressions', function () {
    $result = match (Provider::DEEPGRAM) {
        Provider::DEEPGRAM => 'deepgram-service',
        Provider::GOOGLE => 'google-service',
    };

    expect($result)->toBe('deepgram-service');
});
