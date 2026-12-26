<?php

declare(strict_types=1);

use App\Livewire\Sources\Index;
use App\Livewire\Topics\TopicSources;
use App\Models\Source;
use App\Models\User;
use App\Models\UserSourceSetting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Js;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    // Allow 'disabled' status on SQLite where the MySQL-only enum extension is not applied.
    DB::statement('PRAGMA ignore_check_constraints = 1;');

    $this->user = User::factory()->create(['preferences' => ['auto_tagging' => true]]);
    $this->actingAs($this->user);
});

function followedSourceTagged(User $user, ?string $topic, ?string $purpose = null, string $status = 'active'): Source
{
    $source = Source::factory()->create(['topic' => $topic, 'purpose' => $purpose, 'status_tagging' => Source::STATUS_SUCCESS]);

    UserSourceSetting::create(['user_id' => $user->id, 'source_id' => $source->id, 'status' => $status]);

    return $source;
}

function topicSourceIds(string $topic): array
{
    return array_column(Livewire::test(TopicSources::class, ['topic' => $topic])->get('sources'), 'id');
}

/*
 * Lists followed sources carrying the tag; purpose fallback only applies when topic is null.
 */
it('lists the followed sources that carry the tag on screen', function () {
    $design = followedSourceTagged($this->user, 'design');
    $store = followedSourceTagged($this->user, null, 'store');
    followedSourceTagged($this->user, 'design', status: 'disabled');
    followedSourceTagged($this->user, 'music');
    followedSourceTagged($this->user, 'travel', 'store');
    Source::factory()->create(['topic' => 'design']);

    expect(topicSourceIds('design'))->toBe([$design->id])
        ->and(topicSourceIds('store'))->toBe([$store->id]);
});

it('returns 404 for a key that is not a tag', function () {
    $this->get(route('viewer.topics.sources', 'not-a-tag'))->assertNotFound();
});

/*
 * Deep-link rebuilds the stack with the topic layer below and the sources list above.
 */
it('rebuilds the topic and its source list as layers when the address is opened', function () {
    $this->get('/topics/design/sources')
        ->assertOk()
        ->assertViewHas('viewerDeepLinkStack', fn (array $stack) => array_column($stack, 'url') === [
            route('updates.viewer'),
            route('topics.viewer', 'design'),
            route('viewer.topics.sources', 'design'),
        ]);

    $this->get('/topics/not-a-tag/sources')->assertNotFound();
});

/*
 * Topic's own source list omits the repeated topic tag on rows, unlike the main Sources page.
 */
it('leaves the tag off the rows of a topic\'s own source list', function () {
    followedSourceTagged($this->user, 'design');
    // Tag URL is embedded via Js::from in the Alpine click handler.
    $tagLink = (string) Js::from(route('topics.viewer', 'design'));

    Livewire::test(TopicSources::class, ['topic' => 'design'])
        ->assertDontSee($tagLink, escape: false);

    Livewire::test(Index::class)
        ->assertSee($tagLink, escape: false);
});

it('does not open topic pages to a user who has not opted in to Auto Tagging', function () {
    $this->actingAs(User::factory()->create());

    $this->get(route('topics.show', 'design'))->assertNotFound();
    $this->get(route('topics.sources', 'design'))->assertNotFound();
    $this->get(route('topics.viewer', 'design'))->assertNotFound();
    $this->get(route('viewer.topics.sources', 'design'))->assertNotFound();
});
