<?php

declare(strict_types=1);

use App\Enums\SourceType;
use App\Livewire\GlobalWatchlistHandler;
use App\Livewire\UserUpdates;
use App\Models\ExtractedEmail;
use App\Models\Source;
use App\Models\User;
use App\Models\UserSourceSetting;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Once;
use Livewire\Livewire;

beforeEach(function (): void {
    Cache::flush();
    Once::flush();
});

function sectionEmptyJourneyText(string $html): string
{
    // Visible text only: drop style/svg blocks, tags and extra whitespace.
    $html = preg_replace('#<(style|svg)\b.*?</\1>#s', '', $html) ?? $html;

    return trim(preg_replace('/\s+/', ' ', strip_tags($html)) ?? '');
}

it('renders only the message it is given, and swapping the message swaps the whole text', function (): void {
    $user = User::factory()->create();
    $this->actingAs($user);

    $messages = ['No recommendations yet.', 'All caught up.', 'No recommendations yet.'];

    foreach ($messages as $step => $message) {
        $html = Blade::render('<x-ui.section-empty :message="$message" />', ['message' => $message]);

        expect(sectionEmptyJourneyText($html))->toBe($message, "step {$step}");
        // No caught-up variant: no celebration state, no buttons, no links.
        expect($html)
            ->not->toContain('all-caught-up-state')
            ->not->toContain('<button')
            ->not->toContain('<a ');
    }
});

it('adds nothing but the slot when a caller passes one, and nothing when it does not', function (): void {
    $user = User::factory()->create();
    $this->actingAs($user);

    $plain = Blade::render('<x-ui.section-empty message="Nothing here." />');
    expect(sectionEmptyJourneyText($plain))->toBe('Nothing here.');

    $withSlot = Blade::render('<x-ui.section-empty message="Nothing here.">Extra</x-ui.section-empty>');
    expect(sectionEmptyJourneyText($withSlot))->toBe('Nothing here. Extra');

    // And back to no slot: the extra text is gone again.
    expect(sectionEmptyJourneyText(Blade::render('<x-ui.section-empty message="Nothing here." />')))->toBe('Nothing here.');
});

it('shows the plain empty message in the home Watchlist section as sources are watched and unwatched', function (): void {
    $user = User::factory()->create([
        'created_at' => now()->subDays(60),
        'preferences' => ['home_feed' => ['pulse' => false, 'spotlight' => false]],
    ]);
    $this->actingAs($user);

    $source = Source::factory()->create([
        'source_name' => 'Empty Journey Source',
        'source_type' => SourceType::Email,
        'created_at' => now()->subDays(10),
    ]);
    $setting = UserSourceSetting::factory()->create([
        'user_id' => $user->id,
        'source_id' => $source->id,
        'status' => 'active',
        'watchlist_type' => null,
    ]);
    ExtractedEmail::factory()->create([
        'user_id' => $user->id,
        'source_id' => $source->id,
        'subject' => 'Empty Journey Email',
        'sent_at' => now()->subHours(3),
        'read_at' => null,
    ]);

    // Step 1: nothing watched -> the Watchlist section shows the plain message, no caught-up illustration.
    $home = Livewire::test(UserUpdates::class, ['mode' => 'updates'])->call('loadFeeds');
    $html = $home->html();
    expect($html)->toContain('All caught up.')
        ->and($html)->not->toContain('all-caught-up-state flex');

    // Step 2: watch the source, reload -> the Watchlist section lists the email.
    Livewire::test(GlobalWatchlistHandler::class)->dispatch('toggle-watchlist', sourceId: $source->id);
    expect($setting->fresh()->watchlist_type)->not->toBeNull();

    $watched = Livewire::test(UserUpdates::class, ['mode' => 'updates'])->call('loadFeeds');
    expect(collect($watched->get('watchlist'))->pluck('subject')->all())->toContain('Empty Journey Email');

    // Step 3: unwatch, reload -> plain message again.
    Livewire::test(GlobalWatchlistHandler::class)->dispatch('toggle-watchlist', sourceId: $source->id);
    expect($setting->fresh()->watchlist_type)->toBeNull();

    $unwatched = Livewire::test(UserUpdates::class, ['mode' => 'updates'])->call('loadFeeds');
    expect(collect($unwatched->get('watchlist'))->pluck('subject')->all())->not->toContain('Empty Journey Email')
        ->and($unwatched->html())->toContain('All caught up.');
});
