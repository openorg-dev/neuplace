<?php

declare(strict_types=1);

use App\Livewire\Topics\TopicList;
use App\Models\ExtractedEmail;
use App\Models\Source;
use App\Models\User;
use App\Models\UserSourceSetting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    // Allow 'disabled' status on SQLite where the MySQL-only enum extension is not applied.
    DB::statement('PRAGMA ignore_check_constraints = 1;');

    $this->user = User::factory()->create(['preferences' => ['auto_tagging' => true]]);
    $this->actingAs($this->user);
});

function sourceOnTopic(User $user, ?string $topic, string $status = 'active'): Source
{
    $source = Source::factory()->create(['topic' => $topic, 'status_tagging' => Source::STATUS_SUCCESS]);

    UserSourceSetting::create(['user_id' => $user->id, 'source_id' => $source->id, 'status' => $status]);

    return $source;
}

function updateOn(User $user, Source $source, string $subject): ExtractedEmail
{
    return ExtractedEmail::factory()->create([
        'user_id' => $user->id,
        'source_id' => $source->id,
        'subject' => $subject,
        'sent_at' => now()->subHour(),
    ]);
}

it('gathers everything on the topic, including the source the reader came from', function () {
    $here = sourceOnTopic($this->user, 'design');
    $alsoDesign = sourceOnTopic($this->user, 'design');
    updateOn($this->user, $here, 'From where I already was');
    updateOn($this->user, $alsoDesign, 'From the neighbour');

    Livewire::test(TopicList::class, ['topic' => 'design'])
        ->assertSee('From where I already was')
        ->assertSee('From the neighbour');
});

it('leaves out sources on other topics', function () {
    $design = sourceOnTopic($this->user, 'design');
    $gaming = sourceOnTopic($this->user, 'gaming');
    updateOn($this->user, $design, 'Belongs here');
    updateOn($this->user, $gaming, 'Belongs elsewhere');

    Livewire::test(TopicList::class, ['topic' => 'design'])
        ->assertSee('Belongs here')
        ->assertDontSee('Belongs elsewhere');
});

it('keeps the existing updates of a source the reader disabled', function () {
    $kept = sourceOnTopic($this->user, 'design');
    $silenced = sourceOnTopic($this->user, 'design', status: 'disabled');
    updateOn($this->user, $kept, 'Still wanted');
    updateOn($this->user, $silenced, 'Silenced since, still on the topic');

    Livewire::test(TopicList::class, ['topic' => 'design'])
        ->assertSee('Still wanted')
        ->assertSee('Silenced since, still on the topic');
});

it('never shows an update belonging to somebody else', function () {
    $stranger = User::factory()->create();
    $shared = sourceOnTopic($this->user, 'design');
    UserSourceSetting::create(['user_id' => $stranger->id, 'source_id' => $shared->id, 'status' => 'active']);

    updateOn($this->user, $shared, 'Mine to read');
    updateOn($stranger, $shared, 'Not mine to read');

    Livewire::test(TopicList::class, ['topic' => 'design'])
        ->assertSee('Mine to read')
        ->assertDontSee('Not mine to read');
});

it('says nothing is here rather than showing an empty list', function () {
    sourceOnTopic($this->user, 'design');

    Livewire::test(TopicList::class, ['topic' => 'design'])
        ->assertSee('have sent anything on this topic');
});

it('titles the layer with the configured label, never the raw key', function () {
    $source = sourceOnTopic($this->user, 'design');
    updateOn($this->user, $source, 'An update');

    Livewire::test(TopicList::class, ['topic' => 'design'])
        ->assertSee(config('tagging.topics.design.label'))
        ->assertDontSee('>design<', escape: false);
});

it('refuses a topic key that is not in the closed list', function () {
    $this->get('/topics/cryptozoology/viewer')->assertNotFound();
});

it('serves the layer for a key that is', function () {
    $this->get('/topics/design/viewer')->assertOk();
});

/*
 * Topicless sources fall back to their purpose tag; sources with a topic only appear under that topic.
 */
function sourceOfKind(User $user, ?string $topic, string $purpose): Source
{
    $source = sourceOnTopic($user, $topic);
    $source->update(['purpose' => $purpose]);

    return $source;
}

it('gathers the updates of topicless sources of that kind', function () {
    $reddit = sourceOfKind($this->user, null, 'social_notifications');
    $taggedDesign = sourceOfKind($this->user, 'design', 'social_notifications');
    $bill = sourceOfKind($this->user, null, 'service_notifications');
    updateOn($this->user, $reddit, 'Someone replied to you');
    updateOn($this->user, $taggedDesign, 'Carries its topic instead');
    updateOn($this->user, $bill, 'Your invoice');

    Livewire::test(TopicList::class, ['topic' => 'social_notifications'])
        ->assertSee(config('tagging.purposes.social_notifications.label'))
        ->assertSee('Someone replied to you')
        ->assertDontSee('Carries its topic instead')
        ->assertDontSee('Your invoice');
});

it('serves the layer and the deep link for a kind that is shown', function () {
    $this->get('/topics/social_notifications/viewer')->assertOk();
    $this->get('/topics/social_notifications')->assertOk();
});

it('refuses publication, which is never shown as a tag', function () {
    $this->get('/topics/publication/viewer')->assertNotFound();
    $this->get('/topics/publication')->assertNotFound();
});

/*
 * Topic pages share the same filtered-list shell as Unread and Saved;
 * assert against currentContext rather than transient counter text.
 */
it('wears the same page structure as the other filtered lists', function () {
    $source = sourceOnTopic($this->user, 'design');
    updateOn($this->user, $source, 'An update');

    Livewire::test(TopicList::class, ['topic' => 'design'])
        ->assertSee(config('tagging.topics.design.label'))
        ->assertSee("window.currentContext = 'topics'", escape: false);
});

/*
 * Topic icon is rendered in the secondary slot below the title rather than before it.
 */
it('puts the topic\'s own icon under the title, not in front of it', function () {
    $source = sourceOnTopic($this->user, 'ai_data_science');
    updateOn($this->user, $source, 'An update');

    Livewire::test(TopicList::class, ['topic' => 'ai_data_science'])
        ->assertSee('data-topic-icon="'.config('tagging.topics.ai_data_science.icon').'-fill"', escape: false)
        ->assertDontSee('data-page-icon', escape: false);
});

/*
 * Browser URL for deep-linking; must rebuild the layer on F5 refresh.
 */
it('survives a reload on a topic page', function () {
    $this->get('/topics/design')->assertOk();
});

it('refuses a deep link to a topic that is not in the list', function () {
    $this->get('/topics/cryptozoology')->assertNotFound();
});

it('hands the client a stack that reopens the topic layer', function () {
    $response = $this->get('/topics/design');

    $response->assertOk();

    $stack = $response->viewData('viewerDeepLinkStack') ?? view()->shared('viewerDeepLinkStack');

    // Two layers (Updates + topic): the viewer requires >1 layer to be considered open.
    expect($stack)->toBeArray()->toHaveCount(2)
        ->and($stack[0]['context'])->toBe('updates')
        ->and($stack[1]['context'])->toBe('topics')
        ->and($stack[1]['topic'])->toBe('design')
        ->and($stack[1]['url'])->toContain('/topics/design/viewer')
        ->and($stack[1]['title'])->toBe(config('tagging.topics.design.label'));
});

/*
 * Uncategorized matches the badge set: classified sources with neither topic nor purpose (excluding pending).
 */
it('gathers the updates of classified sources that have no tag to show', function () {
    $untaggedBlank = sourceOnTopic($this->user, null);
    $socialFallback = sourceOfKind($this->user, null, 'social_notifications');
    $pending = sourceOnTopic($this->user, null);
    $pending->update(['status_tagging' => Source::STATUS_PENDING]);
    updateOn($this->user, $untaggedBlank, 'Nothing known at all');
    updateOn($this->user, $socialFallback, 'Shown under its kind');
    updateOn($this->user, $pending, 'Not looked at yet');

    Livewire::test(TopicList::class, ['topic' => 'uncategorized'])
        ->assertSee('Uncategorized')
        ->assertSee('Nothing known at all')
        ->assertDontSee('Shown under its kind')
        ->assertDontSee('Not looked at yet');
});

it('serves the layer and the deep link for uncategorized', function () {
    $this->get('/topics/uncategorized/viewer')->assertOk();
    $this->get('/topics/uncategorized')->assertOk();
});

/*
 * Header summary: total unread count for the topic and this week's active sources count.
 */
it('shows the topic\'s unread count and this week\'s sources in the header', function () {
    $source = sourceOnTopic($this->user, 'ai_data_science');
    updateOn($this->user, $source, 'Unread')->update(['read_at' => null]);
    updateOn($this->user, $source, 'Read')->update(['read_at' => now()]);

    Livewire::test(TopicList::class, ['topic' => 'ai_data_science'])
        ->assertViewHas('topicSummary', fn (array $summary) => $summary['unread'] === 1 && $summary['sources'] === 1)
        ->assertSee('1 New update')
        ->assertSeeText('1 source this week');
});

it('says so when no source on the topic wrote this week', function () {
    sourceOnTopic($this->user, 'ai_data_science');

    Livewire::test(TopicList::class, ['topic' => 'ai_data_science'])
        ->assertSee('No sources active this week')
        ->assertDontSee('sources this week');
});
