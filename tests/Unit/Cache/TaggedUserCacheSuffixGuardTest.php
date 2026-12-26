<?php

use App\Cache\SpotlightSettingsCache;
use Illuminate\Support\Facades\Cache;
use Tests\Feature\Cache\Fakes\FakeSingleUserCache;
use Tests\TestCase;

uses(TestCase::class);

beforeEach(function () {
    Cache::flush();
});

it('throws LogicException when get, put, or remember is called with a suffix on a non-group-flushing cache', function (callable $call) {
    expect($call)->toThrow(LogicException::class, FakeSingleUserCache::class);
})->with([
    'get with suffix' => [fn () => FakeSingleUserCache::get(1, 'page_1')],
    'put with suffix' => [fn () => FakeSingleUserCache::put(1, 'value', 'page_1')],
    'remember with suffix' => [fn () => FakeSingleUserCache::remember(1, fn () => 'value', 'page_1')],
]);

it('allows get, put, and remember with a suffix when flushesGroup is true', function () {
    SpotlightSettingsCache::put(1, ['a'], 'muted');
    expect(SpotlightSettingsCache::get(1, 'muted'))->toBe(['a']);

    $remembered = SpotlightSettingsCache::remember(1, fn () => ['b'], 'weights');
    expect($remembered)->toBe(['b'])
        ->and(SpotlightSettingsCache::get(1, 'weights'))->toBe(['b']);
});

it('allows get, put, and remember without a suffix when flushesGroup is false', function () {
    FakeSingleUserCache::put(1, 'hello');
    expect(FakeSingleUserCache::get(1))->toBe('hello');

    Cache::flush();

    $remembered = FakeSingleUserCache::remember(1, fn () => 'world');
    expect($remembered)->toBe('world')
        ->and(FakeSingleUserCache::get(1))->toBe('world');
});
