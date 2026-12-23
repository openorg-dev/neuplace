<?php

use App\Cache\FeedSnapshotCache;
use App\Cache\WatchlistCache;
use App\Livewire\UserUpdates;
use App\Models\ExtractedEmail;
use App\Models\Source;
use App\Models\User;
use App\Models\UserSourceSetting;
use Carbon\Carbon;
use Livewire\Livewire;

test('guests cannot update timezone', function () {
    $this->post(route('user.timezone.update'), ['timezone' => 'Europe/Istanbul'])
        ->assertRedirect(route('login'));

    $this->postJson(route('user.timezone.update'), ['timezone' => 'Europe/Istanbul'])
        ->assertUnauthorized();
});

test('authenticated user can save a valid IANA timezone', function () {
    $user = User::factory()->create(['timezone' => 'UTC']);
    $otherUser = User::factory()->create(['timezone' => 'UTC']);

    $this->actingAs($user)
        ->postJson(route('user.timezone.update'), ['timezone' => 'Europe/Istanbul'])
        ->assertNoContent();

    expect($user->fresh()->timezone)->toBe('Europe/Istanbul')
        ->and($otherUser->fresh()->timezone)->toBe('UTC');
});

test('backward-compatible IANA timezone names such as Europe/Kiev are accepted', function () {
    // Which legacy names exist depends on the PHP build's tz database, so pick one it has.
    $legacy = array_values(array_diff(
        DateTimeZone::listIdentifiers(DateTimeZone::ALL_WITH_BC),
        DateTimeZone::listIdentifiers(DateTimeZone::ALL),
    ));
    $legacyName = in_array('Europe/Kiev', $legacy, true) ? 'Europe/Kiev' : ($legacy[0] ?? null);

    if ($legacyName === null) {
        $this->markTestSkipped('This PHP build lists no backward-compatible timezone names.');
    }

    $user = User::factory()->create(['timezone' => 'UTC']);

    $this->actingAs($user)
        ->postJson(route('user.timezone.update'), ['timezone' => $legacyName])
        ->assertNoContent();

    expect($user->fresh()->timezone)->toBe($legacyName);
});

test('invalid timezone returns 422 and leaves user timezone unchanged', function () {
    $user = User::factory()->create(['timezone' => 'UTC']);

    $this->actingAs($user)
        ->postJson(route('user.timezone.update'), ['timezone' => 'Mars/Olympus'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('timezone');

    expect($user->fresh()->timezone)->toBe('UTC');
});

test('posting the same timezone is a no-op and does not invalidate caches', function () {
    $user = User::factory()->create(['timezone' => 'Europe/Istanbul']);

    FeedSnapshotCache::remember($user->id, fn () => 'cached-spotlight', 'spotlight');
    WatchlistCache::remember($user->id, fn () => 'cached-watchlist');

    $this->actingAs($user)
        ->postJson(route('user.timezone.update'), ['timezone' => 'Europe/Istanbul'])
        ->assertNoContent();

    expect(FeedSnapshotCache::remember($user->id, fn () => 'recomputed-spotlight', 'spotlight'))->toBe('cached-spotlight')
        ->and(WatchlistCache::remember($user->id, fn () => 'recomputed-watchlist'))->toBe('cached-watchlist');
});

test('changing timezone invalidates WatchlistCache but keeps the feed snapshot, which holds references only', function () {
    $user = User::factory()->create(['timezone' => 'UTC']);

    FeedSnapshotCache::remember($user->id, fn () => 'cached-spotlight', 'spotlight');
    WatchlistCache::remember($user->id, fn () => 'cached-watchlist');

    $this->actingAs($user)
        ->postJson(route('user.timezone.update'), ['timezone' => 'Europe/Istanbul'])
        ->assertNoContent();

    // Cards are built from the database on every render, so the stored list needs no reset.
    expect(FeedSnapshotCache::remember($user->id, fn () => 'recomputed-spotlight', 'spotlight'))->toBe('cached-spotlight')
        ->and(WatchlistCache::remember($user->id, fn () => 'recomputed-watchlist'))->toBe('recomputed-watchlist');
});

test('authenticated head includes user-timezone meta tag and guest does not', function () {
    $user = User::factory()->create(['timezone' => 'Europe/Istanbul']);

    $this->actingAs($user)
        ->get(route('welcome'))
        ->assertOk()
        ->assertSee('<meta name="user-timezone" content="Europe/Istanbul">', false);

    auth()->logout();

    $this->get(route('login'))
        ->assertOk()
        ->assertDontSee('meta name="user-timezone"', false);
});

test('Europe/Istanbul user treats 00:30 local time (21:30 UTC yesterday) as Today in UserUpdates', function () {
    Carbon::setTestNow(Carbon::create(2026, 11, 26, 9, 0, 0, 'Europe/Istanbul'));

    try {
        $istanbulUser = User::factory()->create([
            'timezone' => 'Europe/Istanbul',
            'email_verified_at' => now(),
        ]);
        $utcUser = User::factory()->create([
            'timezone' => 'UTC',
            'email_verified_at' => now(),
        ]);

        $source = Source::factory()->create(['source_name' => 'Nightly Dispatch']);

        foreach ([$istanbulUser, $utcUser] as $user) {
            UserSourceSetting::create([
                'user_id' => $user->id,
                'source_id' => $source->id,
                'status' => 'active',
            ]);

            ExtractedEmail::factory()->create([
                'user_id' => $user->id,
                'source_id' => $source->id,
                'sent_at' => Carbon::create(2026, 11, 26, 0, 30, 0, 'Europe/Istanbul')->utc(),
                'status' => 'done',
            ]);
        }

        $istanbulTitle = Livewire::actingAs($istanbulUser)
            ->test(UserUpdates::class, ['mode' => 'updates'])
            ->call('loadData')
            ->get('mainTitle');

        $utcTitle = Livewire::actingAs($utcUser)
            ->test(UserUpdates::class, ['mode' => 'updates'])
            ->call('loadData')
            ->get('mainTitle');

        expect($istanbulTitle)->toBe("Today's activity")
            ->and($utcTitle)->toBe('Recent updates');
    } finally {
        Carbon::setTestNow();
    }
});

test('settings profile shows user timezone as read-only', function () {
    $user = User::factory()->create([
        'timezone' => 'Europe/Istanbul',
        'email_verified_at' => now(),
    ]);

    $this->actingAs($user)
        ->get(route('settings.viewer', ['page' => 'profile']))
        ->assertOk()
        ->assertSee('Time zone')
        ->assertSee('Europe/Istanbul')
        ->assertSee('Detected automatically from your browser.');
});
