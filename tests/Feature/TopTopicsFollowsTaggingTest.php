<?php

declare(strict_types=1);

use App\Enums\AiProvider;
use App\Jobs\BackfillSourceClassificationJob;
use App\Livewire\Settings\AsideSettings;
use App\Livewire\Settings\SourceSettings;
use App\Models\User;
use App\Services\Ai\AiConnectionHealth;
use App\Services\Ai\AiSettings;
use App\Services\AsidePreferenceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Livewire\Livewire;

uses(RefreshDatabase::class);

const TAGGING_HINT = 'Enable "Describe my sources" in Content settings to use topic widgets.';

beforeEach(function () {
    Bus::fake([BackfillSourceClassificationJob::class]);
    app(AiConnectionHealth::class)->record(app(AiSettings::class)->resolve(), null);
});

function userWithTopTopics(bool $enabled, array $preferences = []): User
{
    $user = User::factory()->create(['preferences' => [
        'aside' => ['widgets' => [
            ['type' => 'recent', 'enabled' => false],
            ['type' => 'top_topics', 'enabled' => $enabled],
        ]],
        ...$preferences,
    ]]);
    test()->actingAs($user);

    return $user;
}

function storedWidgets(User $user): array
{
    return collect(app(AsidePreferenceService::class)->forUser($user->fresh()))->pluck('enabled', 'type')->all();
}

it('follows the switch on, off and on again without a page reload', function () {
    $user = userWithTopTopics(false);
    $home = Livewire::test(AsideSettings::class)->assertSee(TAGGING_HINT);
    $sources = Livewire::test(SourceSettings::class);

    // On: Top topics comes back; order and the other widget stay as the user left them.
    $sources->set('auto_tagging', true)->call('confirmAutoTagging')->assertDispatched('tagging-preference-changed');
    $home->dispatch('tagging-preference-changed')
        ->assertDontSee(TAGGING_HINT)
        ->assertSet('widgets.1.enabled', true);
    expect(storedWidgets($user))->toBe(['recent' => false, 'top_topics' => true]);

    // The user can still hide it on its own.
    $home->call('toggleWidget', 1)->assertSet('widgets.1.enabled', false);
    expect(storedWidgets($user)['top_topics'])->toBeFalse();

    // Off: the row locks again.
    $sources->set('auto_tagging', false)->assertDispatched('tagging-preference-changed');
    $home->dispatch('tagging-preference-changed')->assertSee(TAGGING_HINT);

    // On again: back once more.
    $sources->set('auto_tagging', true)->call('confirmAutoTagging');
    $home->dispatch('tagging-preference-changed')
        ->assertDontSee(TAGGING_HINT)
        ->assertSet('widgets.1.enabled', true);
    expect(storedWidgets($user))->toBe(['recent' => false, 'top_topics' => true]);
});

it('keeps Top topics hidden when the user only agrees to another provider', function () {
    $user = userWithTopTopics(false, [
        'auto_tagging' => true,
        'auto_tagging_provider' => AiProvider::Ollama->value,
    ]);

    Livewire::test(SourceSettings::class)
        ->call('openAutoTaggingModal')
        ->call('confirmAutoTagging');

    expect(storedWidgets($user)['top_topics'])->toBeFalse()
        ->and($user->fresh()->preferences['auto_tagging_provider'])->toBe(app(AiSettings::class)->activeProvider()->value);
});

it('leaves Top topics alone when the user backs out', function () {
    $user = userWithTopTopics(false);

    Livewire::test(SourceSettings::class)->set('auto_tagging', true)->call('cancelAutoTagging');

    expect(storedWidgets($user)['top_topics'])->toBeFalse();
});
