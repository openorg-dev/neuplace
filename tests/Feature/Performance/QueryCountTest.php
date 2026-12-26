<?php

declare(strict_types=1);

use App\Contracts\UpdateQueryService;
use App\Models\ExtractedEmail;
use App\Models\Integration;
use App\Models\Source;
use App\Models\User;
use App\Models\UserSourceSetting;
use App\Services\Viewer\SourcePayloadBuilder;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Once;

uses(RefreshDatabase::class);

function normalizePerfSql(string $sql): string
{
    $sql = preg_replace('/\s+/', ' ', trim($sql));
    $sql = preg_replace("/'[^']*'/", "'?'", $sql);
    $sql = preg_replace('/\b\d+\b/', '?', $sql);
    $sql = preg_replace('/in\s*\((?:\s*\?\s*,?)+\s*\)/i', 'in (?...)', $sql);

    return $sql;
}

function recordRequestQueries(callable $callback): array
{
    $queries = [];
    DB::listen(function ($query) use (&$queries) {
        $queries[] = [
            'sql' => $query->sql,
            'normalized' => normalizePerfSql($query->sql),
        ];
    });

    try {
        $callback();
    } finally {
        DB::getEventDispatcher()->forget(QueryExecuted::class);
    }

    $counts = [];
    foreach ($queries as $q) {
        $counts[$q['normalized']] = ($counts[$q['normalized']] ?? 0) + 1;
    }

    return [
        'total' => count($queries),
        'counts' => $counts,
    ];
}

function seedPerfFixture(): array
{
    DB::statement('PRAGMA ignore_check_constraints = 1;');

    $user = User::factory()->create([
        'preferences' => [
            'auto_tagging' => true,
            'appearance' => ['show_background' => false],
        ],
    ]);

    Integration::create([
        'user_id' => $user->id,
        'provider' => 'gmail',
        'phase' => 'done',
    ]);

    $sources = [];
    for ($i = 0; $i < 6; $i++) {
        $source = Source::factory()->create([
            'topic' => 'design',
            'purpose' => 'publication',
            'status_tagging' => Source::STATUS_SUCCESS,
            'source_type' => 'email',
        ]);
        UserSourceSetting::create([
            'user_id' => $user->id,
            'source_id' => $source->id,
            'status' => 'active',
            'is_favorite' => $i < 2,
            'is_watched' => $i === 2,
            'watchlist_type' => $i === 2 ? 'alert' : null,
            'last_opened_at' => $i < 3 ? now()->subHours($i + 1) : null,
        ]);
        $sources[] = $source;
    }

    foreach ($sources as $idx => $source) {
        for ($j = 0; $j < 3; $j++) {
            ExtractedEmail::factory()->create([
                'user_id' => $user->id,
                'source_id' => $source->id,
                'status' => 'done',
                'read_at' => $j === 0 ? now()->subHour() : null,
                'saved_at' => null,
                'sent_at' => now()->subHours($idx * 3 + $j + 1),
                'processed_at' => now()->subHours($idx * 3 + $j + 1),
                'source_type' => 'email',
            ]);
        }
    }

    return [$user, $sources];
}

it('keeps source viewer queries bounded without duplicate slug, aggregator, or SourceDTO lazy-loads', function () {
    [$user, $sources] = seedPerfFixture();
    $this->actingAs($user);
    Cache::flush();
    Once::flush();

    $result = recordRequestQueries(function () use ($sources) {
        $this->get(route('sources.viewer', $sources[0]->slug))->assertOk();
    });

    expect($result['total'])->toBeLessThanOrEqual(22);

    $slugQueries = collect($result['counts'])
        ->filter(fn ($count, $sql) => str_contains($sql, 'from "sources" where "slug" = ?'))
        ->sum();
    expect($slugQueries)->toBe(1);

    $aggregatorGroupQueries = collect($result['counts'])
        ->filter(fn ($count, $sql) => str_contains($sql, 'group by "e"."source_id"'))
        ->sum();
    expect($aggregatorGroupQueries)->toBeLessThanOrEqual(1);

    // Note: _favorite-item.blade.php (out of scope) still triggers Source::getDisplayDomainAttribute()
    // without user_id filter; check specifically that SourceDTO:58's user_id-scoped fallback is 0.
    $sourceDtoLazyQueries = collect($result['counts'])
        ->filter(fn ($count, $sql) => str_contains($sql, 'from "user_source_settings" where "user_source_settings"."source_id" = ?') && str_contains($sql, '"user_id" = ?'))
        ->sum();
    expect($sourceDtoLazyQueries)->toBe(0);
});

it('still denies unauthorized access on source viewer', function () {
    [$user, $sources] = seedPerfFixture();
    $otherUser = User::factory()->create();
    $this->actingAs($otherUser);

    $response = $this->get(route('sources.viewer', $sources[0]->slug));
    $response->assertOk();
    $response->assertSee('Source Unavailable');
});

it('keeps updates page queries bounded and avoids duplicate unread count and user queries', function () {
    [$user] = seedPerfFixture();
    $this->actingAs($user);
    Cache::flush();
    Once::flush();

    $result = recordRequestQueries(function () {
        $this->get(route('updates.index'))->assertOk();
    });

    expect($result['total'])->toBeLessThanOrEqual(40);

    // The badge count and Spotlight's own count (which leaves out muted sources) are two different
    // queries; each runs exactly once.
    $unreadCountQueries = collect($result['counts'])
        ->filter(fn ($count, $sql) => str_contains($sql, 'select count(*) as aggregate from "extracted_emails"') && str_contains($sql, '"read_at" is null') && ! str_contains($sql, 'not exists'))
        ->sum();
    expect($unreadCountQueries)->toBe(1);

    $spotlightUnreadCountQueries = collect($result['counts'])
        ->filter(fn ($count, $sql) => str_contains($sql, 'select count(*) as aggregate from "extracted_emails"') && str_contains($sql, '"read_at" is null') && str_contains($sql, 'not exists'))
        ->sum();
    expect($spotlightUnreadCountQueries)->toBe(1);

    $userFindQueries = collect($result['counts'])
        ->filter(fn ($count, $sql) => str_contains($sql, 'from "users" where "users"."id" = ?'))
        ->sum();
    expect($userFindQueries)->toBe(0);

    $lazySettingQueries = collect($result['counts'])
        ->filter(fn ($count, $sql) => str_contains($sql, 'from "user_source_settings" where "user_source_settings"."source_id" = ?'))
        ->sum();
    expect($lazySettingQueries)->toBe(0);

    $payloadBuilderSingleQueries = collect($result['counts'])
        ->filter(fn ($count, $sql) => str_contains($sql, 'from "sources" where "id" = ?'))
        ->sum();
    expect($payloadBuilderSingleQueries)->toBe(0);
});

it('keeps topic viewer queries bounded without SourceDTO user_source_settings N+1', function () {
    [$user] = seedPerfFixture();
    $this->actingAs($user);
    Cache::flush();
    Once::flush();

    $result = recordRequestQueries(function () {
        $this->get(route('topics.viewer', 'design'))->assertOk();
    });

    expect($result['total'])->toBeLessThanOrEqual(15);

    // Note: _favorite-item.blade.php (out of scope) still triggers Source::getDisplayDomainAttribute()
    // without user_id filter; check specifically that SourceDTO:58's user_id-scoped fallback is 0.
    $sourceDtoLazyQueries = collect($result['counts'])
        ->filter(fn ($count, $sql) => str_contains($sql, 'from "user_source_settings" where "user_source_settings"."source_id" = ?') && str_contains($sql, '"user_id" = ?'))
        ->sum();
    expect($sourceDtoLazyQueries)->toBe(0);
});

it('produces identical payload from SourcePayloadBuilder::build and buildBatch including metrics', function () {
    [$user, $sources] = seedPerfFixture();
    $this->actingAs($user);

    UserSourceSetting::where('user_id', $user->id)
        ->where('source_id', $sources[0]->id)
        ->update([
            'custom_name' => 'Custom Name',
            'custom_domain' => 'custom.example.com',
        ]);

    $single = SourcePayloadBuilder::build((int) $sources[0]->id);
    $batch = SourcePayloadBuilder::buildBatch([(int) $sources[0]->id, (int) $sources[2]->id]);

    expect($batch)->toHaveKey((int) $sources[0]->id)
        ->and($batch[(int) $sources[0]->id])->toEqual($single);

    $singleWatched = SourcePayloadBuilder::build((int) $sources[2]->id);
    expect($batch[(int) $sources[2]->id])->toEqual($singleWatched);
});

it('invalidates memoized unread count after marking emails as read in the same request', function () {
    [$user, $sources] = seedPerfFixture();
    Once::flush();

    $updateService = app(UpdateQueryService::class);
    $initialUnread = $updateService->getUnreadCount($user->id);
    expect($initialUnread)->toBe(12);

    // Same-request mass update via UpdateService
    $updateService->markSourceAsRead($user->id, $sources[0]->id);
    expect($updateService->getUnreadCount($user->id))->toBe(10);

    // Same-request Eloquent model update
    $email = ExtractedEmail::where('user_id', $user->id)->whereNull('read_at')->firstOrFail();
    $email->update(['read_at' => now()]);
    expect($updateService->getUnreadCount($user->id))->toBe(9);
});
