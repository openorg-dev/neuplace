<?php

use App\Events\Cache\UpdatesIngested;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Cache\Fakes\FakeSingleUserCache;
use Tests\TestCase;

uses(TestCase::class);

beforeEach(function () {
    Cache::flush();
    FakeSingleUserCache::reset();
    config(['user-caches.caches' => [FakeSingleUserCache::class]]);
});

it('defers cache invalidation until the database transaction commits', function () {
    $callsInsideTransaction = null;

    DB::transaction(function () use (&$callsInsideTransaction) {
        UpdatesIngested::dispatch(1, [10]);
        $callsInsideTransaction = FakeSingleUserCache::$invalidateCalls;
    });

    expect($callsInsideTransaction)->toBe(0)
        ->and(FakeSingleUserCache::$invalidateCalls)->toBe(1);
});

it('does not invalidate cache when the database transaction is rolled back', function () {
    DB::beginTransaction();

    try {
        UpdatesIngested::dispatch(1, [10]);
        expect(FakeSingleUserCache::$invalidateCalls)->toBe(0);
    } finally {
        DB::rollBack();
    }

    expect(FakeSingleUserCache::$invalidateCalls)->toBe(0);
});
