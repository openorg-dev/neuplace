<?php

declare(strict_types=1);

use App\Livewire\Sources\Show;
use App\Livewire\Sources\ViewerList;
use App\Models\ExtractedEmail;
use App\Models\Source;
use App\Models\User;
use App\Models\UserSourceSetting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

function viewerUser(bool $optedIn = true): User
{
    $user = User::factory()->create(['preferences' => ['auto_tagging' => $optedIn]]);
    test()->actingAs($user);

    return $user;
}

function updateFrom(User $user, Source $source, string $subject): ExtractedEmail
{
    return ExtractedEmail::factory()->create([
        'user_id' => $user->id,
        'source_id' => $source->id,
        'subject' => $subject,
        'sent_at' => now()->subHour(),
    ]);
}

function followedFor(User $user, array $attributes = []): Source
{
    $source = Source::factory()->create($attributes);

    UserSourceSetting::create([
        'user_id' => $user->id,
        'source_id' => $source->id,
        'status' => 'active',
    ]);

    return $source;
}

it('offers fresh updates from the other sources on the same topic', function () {
    $user = viewerUser();
    $source = followedFor($user, ['topic' => 'design', 'status_tagging' => Source::STATUS_SUCCESS]);
    $neighbour = followedFor($user, [
        'topic' => 'design',
        'status_tagging' => Source::STATUS_SUCCESS,
        'source_name' => 'Nielsen Norman Group',
    ]);
    updateFrom($user, $neighbour, 'Designing for attention');

    Livewire::test(ViewerList::class, ['sourceId' => $source->id])
        ->assertSee('More in '.config('tagging.topics.design.label'))
        ->assertSee('Designing for attention')
        ->assertSee($neighbour->source_name);
});

it('never shows an update belonging to somebody else', function () {
    $user = viewerUser();
    $stranger = User::factory()->create();
    $source = followedFor($user, ['topic' => 'design', 'status_tagging' => Source::STATUS_SUCCESS]);
    $neighbour = followedFor($user, ['topic' => 'design', 'status_tagging' => Source::STATUS_SUCCESS]);

    updateFrom($user, $neighbour, 'Mine to read');
    updateFrom($stranger, $neighbour, 'Not mine to read');

    Livewire::test(ViewerList::class, ['sourceId' => $source->id])
        ->assertSee('Mine to read')
        ->assertDontSee('Not mine to read');
});

it('says nothing is new when the related sources have sent nothing', function () {
    $user = viewerUser();
    $source = followedFor($user, ['topic' => 'design', 'status_tagging' => Source::STATUS_SUCCESS]);
    followedFor($user, ['topic' => 'design', 'status_tagging' => Source::STATUS_SUCCESS]);

    Livewire::test(ViewerList::class, ['sourceId' => $source->id])
        ->assertSee('Nothing new from the other sources');
});

// The section is hidden while the setting is off: a second
// empty state below an empty source repeated "Nothing here to see".
it('hides the section when the reader has not turned the feature on', function () {
    $user = viewerUser(optedIn: false);
    $source = followedFor($user, ['topic' => null, 'status_tagging' => Source::STATUS_PENDING]);

    Livewire::test(ViewerList::class, ['sourceId' => $source->id])
        ->assertDontSee('More like this')
        ->assertDontSee('Describe my sources');
});

/*
 * Section stays hidden when the feature is off, even if the source still holds a stored topic.
 */
it('hides the section after the feature is switched off, even when the source keeps its topic', function () {
    $user = viewerUser(optedIn: false);
    $source = followedFor($user, ['topic' => 'design', 'status_tagging' => Source::STATUS_SUCCESS]);
    $neighbour = followedFor($user, ['topic' => 'design', 'status_tagging' => Source::STATUS_SUCCESS]);
    updateFrom($user, $neighbour, 'Neighbour news');

    Livewire::test(ViewerList::class, ['sourceId' => $source->id])
        ->assertDontSee('Neighbour news')
        ->assertDontSee('More in');
});

it('says it is still working rather than that it found nothing', function () {
    $user = viewerUser();
    $source = followedFor($user, ['topic' => null, 'status_tagging' => Source::STATUS_PENDING]);

    Livewire::test(ViewerList::class, ['sourceId' => $source->id])
        ->assertSee('still working out');
});

/*
 * Broad sources that do not fit a single topic should show an informational message, not an error.
 */
it('treats a source that covers everything as an answer, not a failure', function () {
    $user = viewerUser();
    $source = followedFor($user, ['topic' => null, 'status_tagging' => Source::STATUS_SUCCESS]);

    Livewire::test(ViewerList::class, ['sourceId' => $source->id])
        ->assertSee('covers a bit of everything')
        ->assertDontSee("couldn't");
});

it('says so plainly when this is the only source on its topic', function () {
    $user = viewerUser();
    $source = followedFor($user, ['topic' => 'gaming', 'status_tagging' => Source::STATUS_SUCCESS]);

    Livewire::test(ViewerList::class, ['sourceId' => $source->id])
        ->assertSee('the only source you follow on this topic');
});

it('draws no section at all when the module is switched off', function () {
    config(['recon.modules.related-sources.enabled' => false]);
    $user = viewerUser();
    $source = followedFor($user, ['topic' => 'design', 'status_tagging' => Source::STATUS_SUCCESS]);

    Livewire::test(ViewerList::class, ['sourceId' => $source->id])
        ->assertOk()
        ->assertDontSee('More in')
        ->assertDontSee('More like this');
});

it('renders the rows under their own section name, so selection does not collide', function () {
    $user = viewerUser();
    $source = followedFor($user, ['topic' => 'design', 'status_tagging' => Source::STATUS_SUCCESS]);
    $neighbour = followedFor($user, ['topic' => 'design', 'status_tagging' => Source::STATUS_SUCCESS]);
    $update = updateFrom($user, $neighbour, 'Designing for attention');

    Livewire::test(ViewerList::class, ['sourceId' => $source->id])
        // Row id and section are bound in Alpine x-data for openItem.
        ->assertSee("id: '{$update->id}'", escape: false)
        ->assertSee("section: 'related'", escape: false);
});

/*
 * Blade directives are not compiled inside component tag attributes and would silently break clicks.
 */
it('leaves no uncompiled blade directive in the card markup', function () {
    $user = viewerUser();
    $source = followedFor($user, ['topic' => 'design', 'status_tagging' => Source::STATUS_SUCCESS]);
    followedFor($user, ['topic' => 'design', 'status_tagging' => Source::STATUS_SUCCESS]);

    $html = Livewire::test(ViewerList::class, ['sourceId' => $source->id])->html();

    expect($html)->not->toContain('@js(')
        ->and($html)->not->toContain('@json(');
});

/*
 * "All items loaded" is omitted when another section follows the list.
 */
it('does not announce the end of the list when a section follows it', function () {
    $user = viewerUser();
    $source = followedFor($user, ['topic' => 'design', 'status_tagging' => Source::STATUS_SUCCESS]);

    Livewire::test(ViewerList::class, ['sourceId' => $source->id])
        ->assertDontSee('All items loaded');
});

/*
 * Sources\Show also renders viewer-list, so relatedSources must be available there as well.
 */
it('renders the section on the full source page too', function () {
    $user = viewerUser();
    $source = followedFor($user, ['topic' => 'design', 'status_tagging' => Source::STATUS_SUCCESS]);
    $neighbour = followedFor($user, ['topic' => 'design', 'status_tagging' => Source::STATUS_SUCCESS]);
    updateFrom($user, $neighbour, 'Designing for attention');

    Livewire::test(Show::class, ['source' => $source])
        ->assertSee('More in '.config('tagging.topics.design.label'))
        ->assertSee('Designing for attention');
});
