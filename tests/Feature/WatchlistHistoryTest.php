<?php

declare(strict_types=1);

use App\Cache\FeedSnapshotCache;
use App\Cache\WatchlistCache;
use App\Domain\Updates\DTO\UpdateOptions;
use App\Livewire\UserUpdates;
use App\Models\ExtractedEmail;
use App\Models\Source;
use App\Models\User;
use App\Models\UserSourceSetting;
use App\Services\UpdateService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Js;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    DB::statement('PRAGMA ignore_check_constraints = 1;');

    $this->user = User::factory()->create();
    $this->actingAs($this->user);
});

it('queries read and unread updates of any age from watched sources, excludes unwatched, disabled, and trashed, and paginates', function () {
    $watched = Source::factory()->create(['source_name' => 'Watched']);
    UserSourceSetting::create([
        'user_id' => $this->user->id,
        'source_id' => $watched->id,
        'status' => 'active',
        'watchlist_type' => 'high',
    ]);

    $disabled = Source::factory()->create(['source_name' => 'Disabled Watched']);
    UserSourceSetting::create([
        'user_id' => $this->user->id,
        'source_id' => $disabled->id,
        'status' => 'disabled',
        'watchlist_type' => 'high',
    ]);

    $unwatched = Source::factory()->create(['source_name' => 'Unwatched']);
    UserSourceSetting::create([
        'user_id' => $this->user->id,
        'source_id' => $unwatched->id,
        'status' => 'active',
        'watchlist_type' => null,
    ]);

    $oldRead = ExtractedEmail::factory()->create([
        'user_id' => $this->user->id,
        'source_id' => $watched->id,
        'subject' => 'Old Read Watched',
        'sent_at' => now()->subDays(5),
        'read_at' => now()->subDays(4),
    ]);

    $oldUnread = ExtractedEmail::factory()->create([
        'user_id' => $this->user->id,
        'source_id' => $watched->id,
        'subject' => 'Old Unread Watched',
        'sent_at' => now()->subDays(3),
        'read_at' => null,
    ]);

    $trashed = ExtractedEmail::factory()->create([
        'user_id' => $this->user->id,
        'source_id' => $watched->id,
        'subject' => 'Trashed Watched',
        'sent_at' => now()->subDays(2),
    ]);
    $trashed->delete();

    ExtractedEmail::factory()->create([
        'user_id' => $this->user->id,
        'source_id' => $disabled->id,
        'subject' => 'Disabled Mail',
        'sent_at' => now()->subHour(),
    ]);

    ExtractedEmail::factory()->create([
        'user_id' => $this->user->id,
        'source_id' => $unwatched->id,
        'subject' => 'Unwatched Mail',
        'sent_at' => now()->subHour(),
    ]);

    $options = new UpdateOptions(includeRead: false);
    $page1 = app(UpdateService::class)->forMode($this->user->id, 'watchlist', $options)->paginate(1, ['*'], 'page', 1);

    expect($page1->total())->toBe(2)
        ->and($page1->items()[0]->id)->toBe($oldUnread->id);

    $page2 = app(UpdateService::class)->forMode($this->user->id, 'watchlist', $options)->paginate(1, ['*'], 'page', 2);

    expect($page2->items()[0]->id)->toBe($oldRead->id);
});

it('serves watchlist viewer route for authenticated user and rejects guests', function () {
    $this->get(route('watchlist.viewer'))
        ->assertOk()
        ->assertSee('Watchlist');

    auth()->logout();

    $this->get(route('watchlist.viewer'))
        ->assertRedirect(route('login'));
});

it('resolves watchlist deep link route', function () {
    $watched = Source::factory()->create();
    UserSourceSetting::create([
        'user_id' => $this->user->id,
        'source_id' => $watched->id,
        'status' => 'active',
        'watchlist_type' => 'high',
    ]);

    $email = ExtractedEmail::factory()->create([
        'user_id' => $this->user->id,
        'source_id' => $watched->id,
        'sent_at' => now()->subDays(4),
    ]);

    $this->get(route('updates.show', ['mode' => 'watchlist', 'publicId' => $email->public_id]))
        ->assertOk();
});

it('shows More button on home page when user has watched sources and hides it when none', function () {
    Livewire::test(UserUpdates::class)
        ->call('loadFeeds')
        ->assertDontSeeHtml(route('watchlist.viewer'));

    $watched = Source::factory()->create();
    UserSourceSetting::create([
        'user_id' => $this->user->id,
        'source_id' => $watched->id,
        'status' => 'active',
        'watchlist_type' => 'high',
    ]);

    Livewire::test(UserUpdates::class)
        ->call('loadFeeds')
        ->assertSee('More')
        ->assertSee(Js::from(route('watchlist.viewer')), escape: false);
});

it('marks only active watched sources as read in watchlist mode and clears caches', function () {
    $watched = Source::factory()->create();
    UserSourceSetting::create([
        'user_id' => $this->user->id,
        'source_id' => $watched->id,
        'status' => 'active',
        'watchlist_type' => 'high',
    ]);

    $disabled = Source::factory()->create();
    UserSourceSetting::create([
        'user_id' => $this->user->id,
        'source_id' => $disabled->id,
        'status' => 'disabled',
        'watchlist_type' => 'high',
    ]);

    $unwatched = Source::factory()->create();
    UserSourceSetting::create([
        'user_id' => $this->user->id,
        'source_id' => $unwatched->id,
        'status' => 'active',
        'watchlist_type' => null,
    ]);

    $watchedMail = ExtractedEmail::factory()->create([
        'user_id' => $this->user->id,
        'source_id' => $watched->id,
        'read_at' => null,
    ]);
    $disabledMail = ExtractedEmail::factory()->create([
        'user_id' => $this->user->id,
        'source_id' => $disabled->id,
        'read_at' => null,
    ]);
    $unwatchedMail = ExtractedEmail::factory()->create([
        'user_id' => $this->user->id,
        'source_id' => $unwatched->id,
        'read_at' => null,
    ]);

    WatchlistCache::remember($this->user->id, fn () => ['stale']);
    FeedSnapshotCache::put($this->user->id, ['stale'], 'spotlight');

    Livewire::test(UserUpdates::class, ['mode' => 'watchlist'])
        ->call('markAllAsRead');

    expect($watchedMail->fresh()->read_at)->not->toBeNull()
        ->and($disabledMail->fresh()->read_at)->toBeNull()
        ->and($unwatchedMail->fresh()->read_at)->toBeNull()
        ->and(WatchlistCache::remember($this->user->id, fn () => ['fresh']))->not->toBe(['stale'])
        ->and(FeedSnapshotCache::get($this->user->id, 'spotlight'))->toBe(['stale']);
});
