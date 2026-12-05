<?php

declare(strict_types=1);

use App\Jobs\ProcessSourceMetaJob;
use Illuminate\Support\Facades\Http;

/*
 * Publisher domain comes from the sender address and is externally controlled.
 * Domains resolving to internal addresses must never receive requests
 * (all user-influenced requests must go through SsrfGuard::safeGet).
 */
function fetchMetaFor(string $domain): array
{
    $method = new ReflectionMethod(ProcessSourceMetaJob::class, 'fetchMeta');

    return $method->invoke(new ProcessSourceMetaJob(1, 1, null), $domain);
}

it('sends no request to a domain that resolves to the machine itself', function () {
    Http::fake();

    expect(fetchMetaFor('localhost')['description'])->toBeNull();

    Http::assertNothingSent();
});

it('still reads the description of an ordinary public site', function () {
    Http::fake([
        '*' => Http::response('<html><head><meta name="description" content="Weekly notes on type design."></head></html>'),
    ]);

    expect(fetchMetaFor('example.com')['description'])->toBe('Weekly notes on type design.');
});
