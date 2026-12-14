<?php

declare(strict_types=1);

use App\Livewire\Sources\Index as SourcesIndex;
use App\Livewire\Topics\Index as TopicsIndex;
use App\Livewire\UserUpdates;
use App\Models\ExtractedEmail;
use App\Models\Source;
use App\Models\User;
use App\Models\UserSourceSetting;
use App\Services\UpdateService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    DB::statement('PRAGMA ignore_check_constraints = 1;');
    $this->travelTo(now()->setTime(12, 0));

    $this->user = User::factory()->create(['preferences' => ['auto_tagging' => true]]);
    $this->actingAs($this->user);

    $this->follow = function (?string $topic, ?string $purpose = null, array $setting = [], ?int $daysAgo = null, ?User $user = null): Source {
        $user ??= $this->user;
        $source = Source::factory()->create(['topic' => $topic, 'purpose' => $purpose, 'status_tagging' => Source::STATUS_SUCCESS]);
        UserSourceSetting::create(['user_id' => $user->id, 'source_id' => $source->id, 'status' => 'active', ...$setting]);

        if ($daysAgo !== null) {
            ExtractedEmail::factory()->create(['user_id' => $user->id, 'source_id' => $source->id, 'sent_at' => now()->subDays($daysAgo), 'read_at' => null]);
        }

        return $source;
    };
});

it('lists every followed topic by name, with or without updates this week', function () {
    ($this->follow)('sports', daysAgo: 1);
    ($this->follow)('design', daysAgo: 30);
    ($this->follow)('gaming');
    ($this->follow)('travel', setting: ['status' => 'disabled']);
    ($this->follow)('automotive', user: User::factory()->create());

    $tags = app(UpdateService::class)->allTagsForUser($this->user);
    $labels = array_column($tags, 'label');
    $sorted = $labels;
    sort($sorted);

    expect(array_column($tags, 'key'))->toEqualCanonicalizing(['sports', 'design', 'gaming'])
        ->and($labels)->toBe($sorted)
        ->and(array_column($tags, 'unread', 'key'))->toMatchArray(['sports' => 1, 'design' => 0, 'gaming' => 0])
        ->and(app(UpdateService::class)->countTagsForUser($this->user))->toBe(3);
});

it('lists Uncategorized last, only while a followed source has no topic', function () {
    ($this->follow)('travel', daysAgo: 1);
    ($this->follow)(null, setting: ['status' => 'disabled']);
    ($this->follow)(null, user: User::factory()->create());
    ($this->follow)(null)->update(['status_tagging' => Source::STATUS_PENDING]);

    Livewire::test(TopicsIndex::class)->assertDontSee('Uncategorized')->assertViewHas('topicCount', 1);

    $source = ($this->follow)(null, daysAgo: 1);
    ($this->follow)(null, daysAgo: 30);

    Livewire::test(TopicsIndex::class)
        ->assertSeeInOrder(['Travel', 'Uncategorized'])
        ->assertViewHas('topicCount', 1)
        ->assertViewHas('tags', fn (array $tags) => end($tags)['sources'] === 2 && end($tags)['unread'] === 1);
    expect(app(UpdateService::class)->countTagsForUser($this->user))->toBe(2);
    $this->get(route('topics.viewer', 'uncategorized'))->assertOk();

    // Top topics stays topics only, and leaves once every source has a topic.
    expect(array_column(app(UpdateService::class)->getActiveTags($this->user->id), 'key'))->toBe(['travel']);
    Source::whereNull('topic')->update(['topic' => 'design']);
    Livewire::test(TopicsIndex::class)->assertDontSee('Uncategorized')->assertViewHas('topicCount', 2);
});

it('shows More only while some topics are not on the Sources page', function () {
    $topics = ['sports', 'design', 'gaming', 'travel', 'automotive'];
    foreach ($topics as $topic) {
        ($this->follow)($topic, daysAgo: 1);
    }

    Livewire::test(SourcesIndex::class)->assertSee('Top topics')->assertDontSee('viewer\/topics', escape: false);

    ($this->follow)('marketing');

    Livewire::test(SourcesIndex::class)->assertSee('viewer\/topics', escape: false);
    Livewire::test(TopicsIndex::class)->assertViewHas('tags', fn (array $tags) => count($tags) === 6)->assertSee('Marketing');
});

it('keeps the topics reachable in a week without updates', function () {
    ($this->follow)('design', daysAgo: 30);

    Livewire::test(SourcesIndex::class)
        ->assertDontSee('Top topics')
        ->assertSee('viewer\/topics', escape: false);
});

it('closes the topic pages and the button when sources are no longer described', function () {
    ($this->follow)('design', daysAgo: 1);

    $this->get(route('topics.index'))->assertOk();
    $this->get(route('viewer.topics.index'))->assertOk()->assertSee('Topics');

    $this->user->update(['preferences' => ['auto_tagging' => false]]);

    $this->get(route('topics.index'))->assertNotFound();
    $this->get(route('viewer.topics.index'))->assertNotFound();
    Livewire::test(SourcesIndex::class)->assertDontSee('viewer\/topics', escape: false);
});

it('keeps the Watchlist page reachable after the empty home Watchlist is hidden', function () {
    $icon = 'aria-label="Watchlist"';
    Livewire::test(UserUpdates::class)->call('loadFeeds')->assertDontSee($icon, escape: false);

    $source = ($this->follow)('design', setting: ['watchlist_type' => 'always']);
    Livewire::test(UserUpdates::class)->call('loadFeeds')->assertSee($icon, escape: false)
        ->call('hideEmptyWatchlist')
        ->assertDontSee('Your watched sources are quiet right now.');
    Livewire::test(UserUpdates::class)->call('loadFeeds')->assertSee($icon, escape: false);

    UserSourceSetting::where('source_id', $source->id)->update(['watchlist_type' => null]);
    Livewire::test(UserUpdates::class)->call('loadFeeds')->assertDontSee($icon, escape: false);
});
