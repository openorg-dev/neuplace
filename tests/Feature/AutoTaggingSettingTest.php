<?php

declare(strict_types=1);

use App\Jobs\BackfillSourceClassificationJob;
use App\Livewire\Settings\SourceSettings;
use App\Models\User;
use App\Models\UserNotification;
use App\Services\Ai\AiConnectionHealth;
use App\Services\Ai\AiSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->user = User::factory()->create(['preferences' => []]);
    $this->actingAs($this->user);
    Bus::fake([BackfillSourceClassificationJob::class]);
    app(AiConnectionHealth::class)->record(app(AiSettings::class)->resolve(), null);
});

it('starts switched off for a user who has never seen the setting', function () {
    Livewire::test(SourceSettings::class)->assertSet('auto_tagging', false);

    expect($this->user->fresh()->preferences)->not->toHaveKey('auto_tagging');
});

it('asks before turning it on, and saves nothing until the user agrees', function () {
    Livewire::test(SourceSettings::class)
        ->set('auto_tagging', true)
        ->assertSet('showAutoTaggingModal', true)
        ->assertSet('auto_tagging', false);

    expect($this->user->fresh()->preferences['auto_tagging'] ?? null)->toBeNull();
    Bus::assertNotDispatched(BackfillSourceClassificationJob::class);
});

it('records when the user agreed, not only that they did', function () {
    Livewire::test(SourceSettings::class)
        ->set('auto_tagging', true)
        ->call('confirmAutoTagging')
        ->assertSet('auto_tagging', true);

    $preferences = $this->user->fresh()->preferences;

    expect($preferences['auto_tagging'])->toBeTrue()
        ->and($preferences['auto_tagging_consented_at'])->not->toBeNull();
});

it('queues the existing sources for description once the user agrees', function () {
    Livewire::test(SourceSettings::class)
        ->set('auto_tagging', true)
        ->call('confirmAutoTagging');

    Bus::assertDispatched(
        BackfillSourceClassificationJob::class,
        fn ($job) => $job->userId === $this->user->id,
    );

    expect(UserNotification::where('user_id', $this->user->id)
        ->where('dedup_key', 'sources.auto_tagging.'.$this->user->id)
        ->exists())->toBeTrue();
});

it('leaves the setting off when the user backs out of the modal', function () {
    Livewire::test(SourceSettings::class)
        ->set('auto_tagging', true)
        ->call('cancelAutoTagging')
        ->assertSet('showAutoTaggingModal', false)
        ->assertSet('auto_tagging', false);

    expect($this->user->fresh()->preferences['auto_tagging'] ?? null)->toBeNull();
    Bus::assertNotDispatched(BackfillSourceClassificationJob::class);
});

it('turns off without asking anything', function () {
    $this->user->update(['preferences' => ['auto_tagging' => true]]);

    Livewire::test(SourceSettings::class)
        ->assertSet('auto_tagging', true)
        ->set('auto_tagging', false)
        ->assertSet('showAutoTaggingModal', false);

    expect($this->user->fresh()->preferences['auto_tagging'])->toBeFalse();
});

it('says what happens on every step of turning on, off, on and off again', function () {
    $page = Livewire::test(SourceSettings::class);

    $latest = fn () => UserNotification::where('user_id', $this->user->id)
        ->where('dedup_key', 'sources.auto_tagging.'.$this->user->id)
        ->sole();

    foreach ([1, 2] as $round) {
        $page->set('auto_tagging', true)->call('confirmAutoTagging')->assertDispatched('toast-created');
        expect($latest()->type)->toBe('sources.auto_tagging.started');

        $page->set('auto_tagging', false)->assertDispatched('toast-created');
        expect($latest()->type)->toBe('sources.auto_tagging.stopped')
            ->and($latest()->message)->toContain('Topics are now hidden');
    }
});

/*
 * Render the full settings page to catch any Blade/Flux compilation errors.
 */
it('renders inside the settings page without breaking it', function () {
    $this->get(route('settings.viewer'))
        ->assertOk()
        ->assertSee('Describe my sources');
});

/*
 * Consent copy must enumerate all four ClassificationInput fields and state that
 * YouTube descriptions are read via the user's Google sign-in.
 */
it('names every field it sends, including the source kind', function () {
    Livewire::test(SourceSettings::class)
        ->assertSee('the name shown in Neuplace')
        ->assertSee('its web domain')
        ->assertSee('whether it is an email sender, a feed or a YouTube channel')
        ->assertSee('its public description');
});

it('says that a YouTube description is read with the user\'s Google sign-in', function () {
    Livewire::test(SourceSettings::class)
        ->assertSee('for YouTube channels they come from YouTube, read with your Google sign-in');
});

/*
 * Consent copy must state that newsletter platform descriptions are resolved from the sender address.
 */
it('says that a newsletter platform description is found from the sender address', function () {
    Livewire::test(SourceSettings::class)
        ->assertSee("for newsletters on Substack or beehiiv, from the publication's page on that platform, found from the sender's address", escape: false);
});

it('does not claim every description comes from the publisher', function () {
    Livewire::test(SourceSettings::class)
        ->assertDontSee('the public description from the publisher\'s own site or feed');
});

/*
 * Disabling the setting dispatches events to refresh the aside widget and topic section without a reload.
 */
it('tells the aside and the topic section to refresh when the setting is switched off', function () {
    $this->user->update(['preferences' => ['auto_tagging' => true]]);

    Livewire::test(SourceSettings::class)
        ->set('auto_tagging', false)
        ->assertDispatched('aside-preferences-updated')
        ->assertDispatched('tagging-preference-changed');

    expect($this->user->fresh()->preferences['auto_tagging'])->toBeFalse();
});
