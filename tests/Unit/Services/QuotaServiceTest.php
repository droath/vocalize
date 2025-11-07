<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Storage;
use Droath\Vocalize\Services\QuotaService;
use Droath\Vocalize\Exceptions\StorageQuotaExceededException;

beforeEach(function () {
    // Configure test environment
    config([
        'vocalize.storage.disk' => 'local',
        'vocalize.storage.path' => 'tts',
        'vocalize.storage.quota_mb' => 10, // 10MB quota for testing
    ]);

    // Create a fake storage disk
    Config::set('vocalize.storage.disk', 'local');
    Storage::fake('local');
});

test('quota service calculates user storage usage', function () {
    // Arrange: Create test files for user 1
    $userId = 1;
    Storage::disk('local')->put("tts/{$userId}/2024-01-01/file1.mp3", str_repeat('a', 1024)); // 1KB
    Storage::disk('local')->put("tts/{$userId}/2024-01-01/file2.mp3", str_repeat('b', 2048)); // 2KB
    Storage::disk('local')->put("tts/{$userId}/2024-01-02/file3.mp3", str_repeat('c', 3072)); // 3KB

    // Create files for another user (should not be counted)
    Storage::disk('local')->put('tts/2/2024-01-01/other.mp3', str_repeat('d', 5120)); // 5KB

    $service = app(QuotaService::class);

    // Act
    $usage = $service->calculateUsage($userId);

    // Assert: Should be 6KB (1KB + 2KB + 3KB)
    expect($usage)->toBe(6144)
        ->and($usage)->toBeGreaterThan(0);
});

test('quota service calculates zero usage for user with no files', function () {
    $service = app(QuotaService::class);
    $userId = 999;

    $usage = $service->calculateUsage($userId);

    expect($usage)->toBe(0);
});

test('quota service throws exception when quota exceeded', function () {
    // Arrange: User with existing usage close to limit
    $userId = 1;
    // Create 9MB of existing files
    Storage::disk('local')->put("tts/{$userId}/2024-01-01/existing.mp3", str_repeat('x', 9 * 1024 * 1024));

    $service = app(QuotaService::class);

    // Act & Assert: Try to add 2MB more (should exceed 10MB limit)
    expect(fn () => $service->checkQuota($userId, 2 * 1024 * 1024))
        ->toThrow(StorageQuotaExceededException::class);
});

test('quota service allows synthesis when under quota', function () {
    // Arrange: User with low usage
    $userId = 1;
    Storage::disk('local')->put("tts/{$userId}/2024-01-01/small.mp3", str_repeat('y', 1024 * 1024)); // 1MB

    $service = app(QuotaService::class);

    // Act & Assert: Try to add 2MB more (should be allowed, total 3MB < 10MB)
    $service->checkQuota($userId, 2 * 1024 * 1024);

    // If we reach here without exception, the test passes
    expect(true)->toBeTrue();
});

test('quota exception includes current usage and limit information', function () {
    $userId = 1;
    // Create 9.5MB of files
    Storage::disk('local')->put("tts/{$userId}/2024-01-01/large.mp3", str_repeat('z', (int) (9.5 * 1024 * 1024)));

    $service = app(QuotaService::class);

    try {
        $service->checkQuota($userId, 1 * 1024 * 1024); // Try to add 1MB
        $this->fail('Exception should have been thrown');
    } catch (StorageQuotaExceededException $e) {
        expect($e->getUserId())->toBe($userId)
            ->and($e->getCurrentUsage())->toBeGreaterThan(0)
            ->and($e->getQuotaLimit())->toBe(10 * 1024 * 1024)
            ->and($e->getMessage())->toContain('quota');
    }
});

test('quota service uses configured disk from config', function () {
    // Arrange: Configure custom disk
    config(['vocalize.storage.disk' => 'custom-disk']);
    Storage::fake('custom-disk');

    $userId = 1;
    Storage::disk('custom-disk')->put("tts/{$userId}/2024-01-01/file.mp3", str_repeat('a', 2048));

    $service = app(QuotaService::class);

    // Act
    $usage = $service->calculateUsage($userId);

    // Assert: Should find the file on custom disk
    expect($usage)->toBe(2048);
});

test('quota service generates storage path with organized structure', function () {
    $service = app(QuotaService::class);
    $userId = 42;

    $path = $service->generateStoragePath($userId, 'mp3');

    // Assert: Path should follow tts/{user_id}/{date}/{unique_filename}.mp3
    expect($path)->toStartWith("tts/{$userId}/")
        ->and($path)->toEndWith('.mp3')
        ->and($path)->toContain(date('Y-m-d'));
});

test('quota service generates unique filenames to prevent collisions', function () {
    $service = app(QuotaService::class);
    $userId = 1;

    $path1 = $service->generateStoragePath($userId);
    $path2 = $service->generateStoragePath($userId);

    // Assert: Paths should be different (unique filenames)
    expect($path1)->not->toBe($path2);
});

test('quota service respects configured storage path', function () {
    config(['vocalize.storage.path' => 'custom-tts-path']);

    $service = app(QuotaService::class);
    $path = $service->generateStoragePath(1);

    // Assert: Path should use configured base path
    expect($path)->toStartWith('custom-tts-path/');
});
