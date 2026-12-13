<?php

declare(strict_types=1);

use App\Livewire\Sources\Favorites;
use App\Models\ExtractedEmail;
use App\Models\Source;
use App\Models\User;
use App\Models\UserSourceSetting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    DB::statement('PRAGMA ignore_check_constraints = 1;');

    $this->user = User::factory()->create();
    $this->actingAs($this->user);

    // These tests cover pinning; it is switched off in config for now.
    config(['asides.pinning_enabled' => true]);
});

function createFavoriteGroupingSource(User $user, string $name, array $settings = [], ?string $sentAt = null): Source
{
    $source = Source::factory()->create(['source_name' => $name]);

    UserSourceSetting::create([
        'user_id' => $user->id,
        'source_id' => $source->id,
        'status' => 'active',
        'is_favorite' => true,
        ...$settings,
    ]);

    if ($sentAt !== null) {
        ExtractedEmail::factory()->create([
            'user_id' => $user->id,
            'source_id' => $source->id,
            'sent_at' => $sentAt,
            'read_at' => null,
            'saved_at' => null,
        ]);
    }

    return $source;
}

it('renders pinned favorites in the Pinned group above unpinned favorites and transitions when unpinned', function () {
    $pinned = createFavoriteGroupingSource(
        $this->user,
        'Priority Newsletter',
        ['is_pinned' => true],
        now()->subHours(48)->toDateTimeString(),
    );

    createFavoriteGroupingSource(
        $this->user,
        'Regular Favorite',
        ['is_pinned' => false],
        now()->subMinutes(10)->toDateTimeString(),
    );

    $component = Livewire::test(Favorites::class)
        ->assertSee('>Pinned<', escape: false)
        ->assertSeeInOrder(['>Pinned<', 'Priority Newsletter', 'Regular Favorite'], escape: false)
        ->assertSee("wire:key=\"favorites-pinned-{$pinned->id}\"", escape: false)
        ->assertDontSee('Show inactive');

    // Unpin the source and refresh via favorite-toggled -> Pinned group disappears, source moves to active list
    UserSourceSetting::where('user_id', $this->user->id)
        ->where('source_id', $pinned->id)
        ->update(['is_pinned' => false]);

    $component
        ->dispatch('favorite-toggled')
        ->assertDontSee('>Pinned<', escape: false)
        ->assertDontSee("wire:key=\"favorites-pinned-{$pinned->id}\"", escape: false)
        ->assertSee("wire:key=\"favorites-active-{$pinned->id}\"", escape: false)
        ->assertSeeInOrder(['Regular Favorite', 'Priority Newsletter']);
});

it('folds stale favorites into Inactive (24h+) only when more than 7 unpinned active favorites exist', function () {
    // Pinned stale source stays in Pinned and must not count toward the > 7 unpinned threshold
    $pinnedStale = createFavoriteGroupingSource(
        $this->user,
        'Pinned Old Source',
        ['is_pinned' => true],
        now()->subDays(5)->toDateTimeString(),
    );

    // 7 unpinned active favorites: 5 recent (<24h) + 2 stale (>24h / no mail) -> threshold NOT crossed
    foreach (range(1, 5) as $i) {
        createFavoriteGroupingSource(
            $this->user,
            "Fresh Fav {$i}",
            ['is_pinned' => false],
            now()->subHours($i)->toDateTimeString(),
        );
    }

    $staleWithOldMail = createFavoriteGroupingSource(
        $this->user,
        'Stale Old Mail',
        ['is_pinned' => false],
        now()->subHours(30)->toDateTimeString(),
    );

    $staleNoMail = createFavoriteGroupingSource(
        $this->user,
        'Stale No Mail',
        ['is_pinned' => false],
        null,
    );

    $component = Livewire::test(Favorites::class)
        ->assertSee('Pinned')
        ->assertSee('Pinned Old Source')
        ->assertSee('Fresh Fav 1')
        ->assertSee('Stale Old Mail')
        ->assertSee('Stale No Mail')
        ->assertDontSee('Show inactive')
        ->assertSee("wire:key=\"favorites-active-{$staleWithOldMail->id}\"", escape: false)
        ->assertSee("wire:key=\"favorites-active-{$staleNoMail->id}\"", escape: false);

    // Add 8th unpinned favorite -> crosses > 7 threshold -> stale sources fold into Inactive (24h+)
    $eighth = createFavoriteGroupingSource(
        $this->user,
        'Fresh Fav 6',
        ['is_pinned' => false],
        now()->subMinutes(5)->toDateTimeString(),
    );

    $component
        ->dispatch('favorite-toggled')
        ->assertSee('Pinned')
        ->assertSee('Show inactive')
        ->assertSeeInOrder(['Pinned', 'Pinned Old Source', 'Fresh Fav 6', 'Fresh Fav 1', 'Show inactive', 'Stale Old Mail', 'Stale No Mail'])
        ->assertSee("wire:key=\"favorites-pinned-{$pinnedStale->id}\"", escape: false)
        ->assertSee("wire:key=\"favorites-active-{$eighth->id}\"", escape: false)
        ->assertSee("wire:key=\"favorites-inactive-{$staleWithOldMail->id}\"", escape: false)
        ->assertSee("wire:key=\"favorites-inactive-{$staleNoMail->id}\"", escape: false);

    // Unfavorite the 8th source -> drops back to 7 unpinned -> Inactive (24h+) fold disappears
    UserSourceSetting::where('user_id', $this->user->id)
        ->where('source_id', $eighth->id)
        ->update(['is_favorite' => false]);

    $component
        ->dispatch('favorite-toggled')
        ->assertDontSee('Show inactive')
        ->assertSee("wire:key=\"favorites-active-{$staleWithOldMail->id}\"", escape: false)
        ->assertSee("wire:key=\"favorites-active-{$staleNoMail->id}\"", escape: false);
});

it('lists pinned favorites with the others and offers no Pin while pinning is switched off', function () {
    config(['asides.pinning_enabled' => false]);

    $pinned = createFavoriteGroupingSource($this->user, 'Priority Newsletter', ['is_pinned' => true], now()->subMinutes(5)->toDateTimeString());
    createFavoriteGroupingSource($this->user, 'Regular Favorite', ['is_pinned' => false], now()->subMinutes(10)->toDateTimeString());

    Livewire::test(Favorites::class)
        ->assertDontSee('>Pinned<', escape: false)
        ->assertSee("wire:key=\"favorites-active-{$pinned->id}\"", escape: false)
        ->assertDontSee('togglePin', escape: false);
});

it('always shows the five latest favorites, even when nothing arrived in the last 24 hours', function () {
    createFavoriteGroupingSource($this->user, 'Never Sent', ['is_pinned' => false], null);

    $stale = [];
    foreach (range(1, 8) as $days) {
        $stale[$days] = createFavoriteGroupingSource(
            $this->user,
            "Quiet {$days}",
            ['is_pinned' => false],
            now()->subDays($days + 1)->toDateTimeString(),
        );
    }

    // Nothing is fresh: the five latest stay visible, the rest are folded
    $component = Livewire::test(Favorites::class)
        ->assertSeeInOrder(['Quiet 1', 'Quiet 2', 'Quiet 3', 'Quiet 4', 'Quiet 5', 'Show inactive', 'Quiet 6', 'Quiet 7', 'Quiet 8', 'Never Sent'])
        ->assertSee("wire:key=\"favorites-active-{$stale[5]->id}\"", escape: false)
        ->assertSee("wire:key=\"favorites-inactive-{$stale[6]->id}\"", escape: false);

    // One fresh source takes the first place and pushes the fifth quiet one down
    createFavoriteGroupingSource($this->user, 'Fresh One', ['is_pinned' => false], now()->subHour()->toDateTimeString());

    $component
        ->dispatch('favorite-toggled')
        ->assertSeeInOrder(['Fresh One', 'Quiet 1', 'Quiet 4', 'Show inactive', 'Quiet 5', 'Never Sent'])
        ->assertSee("wire:key=\"favorites-active-{$stale[4]->id}\"", escape: false)
        ->assertSee("wire:key=\"favorites-inactive-{$stale[5]->id}\"", escape: false);
});
