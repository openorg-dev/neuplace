<?php

declare(strict_types=1);

use App\Livewire\Sources\ViewerList;
use App\Models\Source;
use App\Models\User;
use App\Models\UserSourceSetting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->user = User::factory()->create(['preferences' => ['auto_tagging' => true]]);
    $this->actingAs($this->user);
});

function followedSourceWithTags(User $user, ?string $topic, ?string $purpose): Source
{
    $source = Source::factory()->create(['topic' => $topic, 'purpose' => $purpose]);

    UserSourceSetting::create([
        'user_id' => $user->id,
        'source_id' => $source->id,
        'status' => 'active',
    ]);

    return $source;
}

/*
 * Displays a single tag (topic if present, otherwise purpose); publication is never shown.
 */
it('shows the topic in the source header and keeps the kind out of it', function () {
    $source = followedSourceWithTags($this->user, 'design', 'publication');

    Livewire::test(ViewerList::class, ['sourceId' => $source->id])
        ->assertSee(config('tagging.topics.design.label'))
        ->assertDontSee(config('tagging.purposes.publication.label'));
});

it('shows nothing at all for a source nothing could be worked out about', function () {
    $source = followedSourceWithTags($this->user, null, null);

    Livewire::test(ViewerList::class, ['sourceId' => $source->id])
        ->assertOk()
        ->assertDontSee(config('tagging.purposes.publication.label'));
});

it('falls back to the kind when there is no topic, and makes it open its own page', function () {
    $source = followedSourceWithTags($this->user, null, 'social_notifications');

    Livewire::test(ViewerList::class, ['sourceId' => $source->id])
        ->assertSee(config('tagging.purposes.social_notifications.label'))
        ->assertSee('topics\/social_notifications\/viewer', escape: false);
});

it('never falls back to publication, which says nothing about a source', function () {
    $source = followedSourceWithTags($this->user, null, 'publication');

    Livewire::test(ViewerList::class, ['sourceId' => $source->id])
        ->assertOk()
        ->assertDontSee(config('tagging.purposes.publication.label'));
});

it('shows only the topic when a source has both', function () {
    $source = followedSourceWithTags($this->user, 'design', 'social_notifications');

    Livewire::test(ViewerList::class, ['sourceId' => $source->id])
        ->assertSee(config('tagging.topics.design.label'))
        ->assertDontSee(config('tagging.purposes.social_notifications.label'));
});

it('does not print a label for a key that has left the list', function () {
    $source = followedSourceWithTags($this->user, 'typography', 'publication');

    Livewire::test(ViewerList::class, ['sourceId' => $source->id])
        ->assertOk()
        ->assertDontSee('typography')
        ->assertDontSee('Typography');
});

/*
 * Distinguish classified-with-no-topic (Uncategorized) from pending classification (hidden).
 */
it('marks a source that genuinely sits in no single topic', function () {
    $source = followedSourceWithTags($this->user, null, 'publication');
    $source->update(['status_tagging' => Source::STATUS_SUCCESS]);

    Livewire::test(ViewerList::class, ['sourceId' => $source->id])
        ->assertSee('Uncategorized')
        ->assertDontSee('not found')
        ->assertDontSee("couldn't");
});

it('stays quiet while the classification has not run yet', function () {
    $source = followedSourceWithTags($this->user, null, null);
    $source->update(['status_tagging' => Source::STATUS_PENDING]);

    Livewire::test(ViewerList::class, ['sourceId' => $source->id])
        ->assertDontSee('Uncategorized');
});

it('shows the topic itself rather than the placeholder when there is one', function () {
    $source = followedSourceWithTags($this->user, 'design', 'publication');
    $source->update(['status_tagging' => Source::STATUS_SUCCESS]);

    Livewire::test(ViewerList::class, ['sourceId' => $source->id])
        ->assertSee(config('tagging.topics.design.label'))
        ->assertDontSee('Uncategorized');
});

it('makes the topic badge open everything on that topic', function () {
    $source = followedSourceWithTags($this->user, 'design', 'publication');

    Livewire::test(ViewerList::class, ['sourceId' => $source->id])
        ->assertSee('stackViewer.push', escape: false)
        ->assertSee('topics', escape: false)
        // Blade directives are not compiled inside component tag attributes and would silently break clicks.
        ->assertDontSee('@js(', escape: false);
});

/*
 * "Uncategorized" is clickable so users can browse and edit untagged sources.
 */
it('makes the uncategorized badge open the list of untagged sources', function () {
    $source = followedSourceWithTags($this->user, null, 'publication');
    $source->update(['status_tagging' => Source::STATUS_SUCCESS]);

    Livewire::test(ViewerList::class, ['sourceId' => $source->id])
        ->assertSee('Uncategorized')
        ->assertSee('topics\/uncategorized\/viewer', escape: false);
});

it('offers no link at all while the classification has not run', function () {
    $source = followedSourceWithTags($this->user, null, null);
    $source->update(['status_tagging' => Source::STATUS_PENDING]);

    Livewire::test(ViewerList::class, ['sourceId' => $source->id])
        ->assertOk()
        ->assertDontSee('topics\/', escape: false);
});

it('shows the topic on the source list row, and only the topic', function () {
    followedSourceWithTags($this->user, 'design', 'publication');

    Livewire::test(\App\Livewire\Sources\Index::class)
        ->assertSee(config('tagging.topics.design.label'))
        // Only one badge per row on the source list.
        ->assertDontSee(config('tagging.purposes.publication.label'))
        // Js::from escapes forward slashes in the rendered markup.
        ->assertSee('topics\/design\/viewer', escape: false);
});

it('shows the kind on the source list row when there is no topic', function () {
    followedSourceWithTags($this->user, null, 'social_notifications');

    Livewire::test(\App\Livewire\Sources\Index::class)
        ->assertSee(config('tagging.purposes.social_notifications.label'))
        ->assertSee('topics\/social_notifications\/viewer', escape: false);
});

it('marks a classified source with nothing to show on the source list row', function () {
    $source = followedSourceWithTags($this->user, null, 'publication');
    $source->update(['status_tagging' => Source::STATUS_SUCCESS]);

    Livewire::test(\App\Livewire\Sources\Index::class)
        ->assertSee('Uncategorized');
});

it('stays quiet on the source list row while the classification has not run', function () {
    $source = followedSourceWithTags($this->user, null, null);
    $source->update(['status_tagging' => Source::STATUS_PENDING]);

    Livewire::test(\App\Livewire\Sources\Index::class)
        ->assertOk()
        ->assertDontSee('Uncategorized');
});

it('shows no tag in the source header to a user who has not opted in to Auto Tagging', function () {
    $user = User::factory()->create();
    $this->actingAs($user);
    $source = followedSourceWithTags($user, 'design', 'store');

    Livewire::test(ViewerList::class, ['sourceId' => $source->id])
        ->assertDontSee(config('tagging.topics.design.label'))
        ->assertDontSee(config('tagging.purposes.store.label'));
});
