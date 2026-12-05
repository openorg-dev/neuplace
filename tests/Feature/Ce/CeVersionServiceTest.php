<?php

use App\Services\Ce\CeUpdateService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

it('fetches and caches a newer CE release when manifest is valid', function () {
    config([
        'app.version' => 'v0.6.3',
        'neuplace.ce.version_url' => 'https://neuplace.app/ce/latest.json',
    ]);

    $digest = 'sha256:'.str_repeat('a', 64);

    Http::fake([
        'https://neuplace.app/ce/latest.json' => Http::response([
            'version' => 'v0.7.0',
            'digest' => $digest,
            'notes_url' => 'https://neuplace.app/changelog/v0.7.0',
        ], 200),
    ]);

    $this->artisan('ce:check-version')->assertSuccessful();

    $service = app(CeUpdateService::class);
    $cached = $service->cachedRelease();

    expect($cached)->not->toBeNull()
        ->and($cached['version'])->toBe('v0.7.0')
        ->and($cached['digest'])->toBe($digest)
        ->and($cached['notes_url'])->toBe('https://neuplace.app/changelog/v0.7.0')
        ->and($service->isUpdateAvailable())->toBeTrue();
});

it('reports no update for equal, older, or dev versions', function (string $appVersion) {
    config([
        'app.version' => $appVersion,
        'neuplace.ce.version_url' => 'https://neuplace.app/ce/latest.json',
    ]);

    Http::fake([
        'https://neuplace.app/ce/latest.json' => Http::response([
            'version' => 'v0.7.0',
            'digest' => 'sha256:'.str_repeat('b', 64),
            'notes_url' => 'https://neuplace.app/changelog/v0.7.0',
        ], 200),
    ]);

    $this->artisan('ce:check-version')->assertSuccessful();

    expect(app(CeUpdateService::class)->isUpdateAvailable())->toBeFalse();
})->with(['v0.7.0', 'v0.8.0', 'dev', 'unknown']);

it('fails silently and keeps prior cache on HTTP errors or invalid manifest fields', function (Closure $mockResponse) {
    config([
        'app.version' => 'v0.6.3',
        'neuplace.ce.version_url' => 'https://neuplace.app/ce/latest.json',
    ]);

    $prior = [
        'version' => 'v0.6.9',
        'digest' => 'sha256:'.str_repeat('c', 64),
        'notes_url' => 'https://neuplace.app/changelog/v0.6.9',
        'checked_at' => '2026-11-27T00:00:00Z',
    ];
    Cache::put(CeUpdateService::CACHE_KEY, $prior, now()->addHours(24));

    Http::fake([
        'https://neuplace.app/ce/latest.json' => $mockResponse,
    ]);

    $this->artisan('ce:check-version')->assertSuccessful();

    $cached = app(CeUpdateService::class)->cachedRelease();
    expect($cached['version'])->toBe('v0.6.9')
        ->and($cached['digest'])->toBe($prior['digest']);
})->with([
    'server 500' => [fn () => Http::response('Server Error', 500)],
    'invalid json' => [fn () => Http::response('not-json', 200)],
    'invalid digest' => [fn () => Http::response([
        'version' => 'v0.7.0',
        'digest' => 'sha256:short',
        'notes_url' => 'https://neuplace.app/changelog/v0.7.0',
    ], 200)],
    'insecure notes_url' => [fn () => Http::response([
        'version' => 'v0.7.0',
        'digest' => 'sha256:'.str_repeat('d', 64),
        'notes_url' => 'http://neuplace.app/changelog/v0.7.0',
    ], 200)],
    'invalid version string' => [fn () => Http::response([
        'version' => 'v0.7.0;rm',
        'digest' => 'sha256:'.str_repeat('e', 64),
        'notes_url' => 'https://neuplace.app/changelog/v0.7.0',
    ], 200)],
]);
