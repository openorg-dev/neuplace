<?php

declare(strict_types=1);

use App\Models\ExtractedEmail;
use App\Models\Source;
use App\Models\User;
use App\Models\UserSourceSetting;
use App\Services\UpdateService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

beforeEach(function () {
    // Allow 'disabled' status on SQLite where the MySQL-only enum extension is not applied.
    DB::statement('PRAGMA ignore_check_constraints = 1;');

    // Today vs. older activity uses calendar day boundaries; pin to midday to avoid midnight rollover.
    $this->travelTo(now()->setTime(12, 0));

    $this->user = User::factory()->create(['preferences' => ['auto_tagging' => true]]);
});

function activeSource(User $user, ?string $topic, ?string $purpose = null, string $status = 'active'): Source
{
    $source = Source::factory()->create(['topic' => $topic, 'purpose' => $purpose, 'status_tagging' => Source::STATUS_SUCCESS]);

    UserSourceSetting::create(['user_id' => $user->id, 'source_id' => $source->id, 'status' => $status]);

    return $source;
}

function messagesFrom(User $user, Source $source, int $count, array $attributes = []): void
{
    ExtractedEmail::factory()->count($count)->create([
        'user_id' => $user->id,
        'source_id' => $source->id,
        'sent_at' => now()->subDay(),
        'read_at' => null,
        ...$attributes,
    ]);
}

function activeTagKeys(User $user): array
{
    return array_column(app(UpdateService::class)->getActiveTags($user->id), 'key');
}

/*
 * Tags are ranked by active source count, not message volume, so a single noisy source does not dominate.
 */
it('ranks tags by how many sources were active, not by how many messages', function () {
    messagesFrom($this->user, activeSource($this->user, 'sports'), 30);

    foreach (range(1, 3) as $i) {
        messagesFrom($this->user, activeSource($this->user, 'design'), 1);
    }

    $tags = app(UpdateService::class)->getActiveTags($this->user->id);

    expect(array_column($tags, 'key'))->toBe(['design', 'sports'])
        ->and($tags[0])->toMatchArray(['label' => 'Design', 'sources' => 3, 'unread' => 3])
        ->and($tags[1])->toMatchArray(['sources' => 1, 'unread' => 30]);
});

it('uses the tag shown on screen, and leaves out sources without one', function () {
    messagesFrom($this->user, activeSource($this->user, null, 'store'), 1);
    messagesFrom($this->user, activeSource($this->user, 'design', 'store'), 1);
    messagesFrom($this->user, activeSource($this->user, null, null), 1);

    expect(activeTagKeys($this->user))->toBe(['design', 'store']);
});

it('counts only recent messages from sources the user has not disabled', function () {
    messagesFrom($this->user, activeSource($this->user, 'design'), 1, ['sent_at' => now()->subDays(10)]);
    messagesFrom($this->user, activeSource($this->user, 'music', status: 'disabled'), 1);
    messagesFrom(User::factory()->create(), activeSource($this->user, 'travel'), 1);

    expect(activeTagKeys($this->user))->toBe([]);
});

it('counts only unread messages beside the tag', function () {
    $source = activeSource($this->user, 'design');
    messagesFrom($this->user, $source, 2);
    messagesFrom($this->user, $source, 3, ['read_at' => now()]);

    expect(app(UpdateService::class)->getActiveTags($this->user->id)[0]['unread'])->toBe(2);
});

it('shows the strip between today and older activity on the home page', function () {
    $this->actingAs($this->user);
    $design = activeSource($this->user, 'design');
    $music = activeSource($this->user, 'music');
    messagesFrom($this->user, $design, 1, ['sent_at' => now()->subMinutes(5)]);
    messagesFrom($this->user, $music, 1, ['sent_at' => now()->subDays(2)]);

    $this->get(route('updates.index'))->assertOk();

    Livewire\Livewire::test(App\Livewire\UserUpdates::class)
        ->call('loadFeeds')
        ->assertSeeInOrder(["Today's activity", 'Active this week', 'Older activity']);
});

it('leaves the strip out when there is only one tag to show', function () {
    $this->actingAs($this->user);
    $design = activeSource($this->user, 'design');
    messagesFrom($this->user, $design, 1, ['sent_at' => now()->subMinutes(5)]);
    messagesFrom($this->user, $design, 1, ['sent_at' => now()->subDays(2)]);

    Livewire\Livewire::test(App\Livewire\UserUpdates::class)
        ->call('loadFeeds')
        ->assertSee('Older activity')
        ->assertDontSee('Active this week');
});

it('shows the three sources that wrote most recently under each tag', function () {
    foreach ([5, 1, 3, 2] as $daysAgo) {
        $source = activeSource($this->user, 'design');
        $source->update(['source_name' => "Wrote {$daysAgo}d ago", 'source_icon' => "https://example.com/{$daysAgo}.png"]);
        messagesFrom($this->user, $source, 1, ['sent_at' => now()->subDays($daysAgo)]);
    }

    $tag = app(UpdateService::class)->getActiveTags($this->user->id)[0];

    expect($tag['sources'])->toBe(4)
        ->and(array_column($tag['faces'], 'name'))->toBe(['Wrote 1d ago', 'Wrote 2d ago', 'Wrote 3d ago']);
});

/*
 * Sources without an avatar image render as initials and are skipped in favor of the next source with an avatar.
 */
it('skips sources without an avatar image and takes the next one', function () {
    foreach ([5, 1, 3, 2] as $daysAgo) {
        $source = activeSource($this->user, 'design');
        $source->update([
            'source_name' => "Wrote {$daysAgo}d ago",
            'primary_domain' => null,
            'source_icon' => $daysAgo === 1 ? null : "https://example.com/{$daysAgo}.png",
        ]);
        messagesFrom($this->user, $source, 1, ['sent_at' => now()->subDays($daysAgo)]);
    }

    $tag = app(UpdateService::class)->getActiveTags($this->user->id)[0];

    expect(array_column($tag['faces'], 'name'))->toBe(['Wrote 2d ago', 'Wrote 3d ago', 'Wrote 5d ago']);
});

/*
 * Disabling a source must evict it from the cached strip immediately.
 */
it('drops a disabled source from the cached strip right away', function () {
    $this->actingAs($this->user);
    $sports = activeSource($this->user, 'sports');
    messagesFrom($this->user, $sports, 1);
    messagesFrom($this->user, activeSource($this->user, 'design'), 1);

    $strip = fn () => array_column((new \App\Livewire\UserUpdates)->activeTags(), 'key');

    expect($strip())->toContain('sports');

    app(\App\Services\UserSourceSettingService::class)->toggleDisable($this->user->id, $sports->id);

    expect($strip())->not->toContain('sports');
});

/*
 * Tags live on the shared source; users who have not opted in to Auto Tagging must not see the strip.
 */
it('leaves the strip out for a user who has not opted in to Auto Tagging', function () {
    $user = User::factory()->create();
    $this->actingAs($user);
    $design = activeSource($user, 'design');
    $music = activeSource($user, 'music');
    messagesFrom($user, $design, 1, ['sent_at' => now()->subMinutes(5)]);
    messagesFrom($user, $music, 1, ['sent_at' => now()->subDays(2)]);

    Livewire\Livewire::test(App\Livewire\UserUpdates::class)
        ->call('loadFeeds')
        ->assertSee('Older activity')
        ->assertDontSee('Active this week');
});

it('renders the active topics widget with topic viewer links and no unread counts when auto-tagging is enabled', function () {
    $this->actingAs($this->user);
    $design = activeSource($this->user, 'design');
    messagesFrom($this->user, $design, 2);

    Livewire\Livewire::test(App\Livewire\Topics\Active::class)
        ->assertSee('Design')
        ->assertDontSeeHtml('tabular-nums')
        ->assertSee(\Illuminate\Support\Js::from(route('topics.viewer', 'design')), escape: false)
        ->assertSee("aside-widget-has-items', { key: 'top_topics', hasItems: true }", escape: false);
});

it('keeps the active topics widget empty when auto-tagging is disabled or no tags are active', function () {
    $optedOut = User::factory()->create();
    $this->actingAs($optedOut);
    messagesFrom($optedOut, activeSource($optedOut, 'design'), 2);

    Livewire\Livewire::test(App\Livewire\Topics\Active::class)
        ->assertDontSee('Design')
        ->assertSee("aside-widget-has-items', { key: 'top_topics', hasItems: false }", escape: false);

    $this->actingAs($this->user);

    Livewire\Livewire::test(App\Livewire\Topics\Active::class)
        ->assertDontSee('Design')
        ->assertSee("aside-widget-has-items', { key: 'top_topics', hasItems: false }", escape: false);
});

it('refreshes the active topics widget when source status changes', function () {
    $this->actingAs($this->user);
    $sports = activeSource($this->user, 'sports');
    messagesFrom($this->user, $sports, 1);

    $widget = Livewire\Livewire::test(App\Livewire\Topics\Active::class)
        ->assertSee('Sports');

    app(\App\Services\UserSourceSettingService::class)->toggleDisable($this->user->id, $sports->id);

    $widget->dispatch('business.list.status.changed')
        ->assertDontSee('Sports');
});

it('places active this week above recent in the updates aside and keeps the aside visible when only active tags exist', function () {
    $this->actingAs($this->user);
    messagesFrom($this->user, activeSource($this->user, 'design'), 1);

    $this->blade('<x-viewer />')
        ->assertSeeInOrder(['Top topics', 'Recent'])
        ->assertSee("aside-widget-has-items', { key: 'top_topics', hasItems: true }", escape: false)
        ->assertSee("aside-widget-has-items', { key: 'recent', hasItems: false }", escape: false)
        ->assertSee('Design');
});
