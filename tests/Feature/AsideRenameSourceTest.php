<?php

declare(strict_types=1);

use App\Livewire\Concerns\HandlesSourceRename;
use App\Livewire\Sources\Favorites;
use App\Livewire\Sources\Recent;
use App\Livewire\Topics\Custom;
use App\Models\ExtractedEmail;
use App\Models\Source;
use App\Models\User;
use App\Models\UserSourceSetting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Component;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    DB::statement('PRAGMA ignore_check_constraints = 1;');

    $this->user = User::factory()->create([
        'preferences' => ['auto_tagging' => true],
    ]);
    $this->actingAs($this->user);
});

function createRenameableSource(User $user, string $name, array $settings = [], array $sourceAttrs = [], array $emailAttrs = []): Source
{
    $source = Source::factory()->create([
        'source_name' => $name,
        ...$sourceAttrs,
    ]);

    UserSourceSetting::create([
        'user_id' => $user->id,
        'source_id' => $source->id,
        'status' => 'active',
        ...$settings,
    ]);

    ExtractedEmail::factory()->create([
        'user_id' => $user->id,
        'source_id' => $source->id,
        'sent_at' => now()->subMinutes(10),
        'read_at' => null,
        'saved_at' => null,
        ...$emailAttrs,
    ]);

    return $source;
}

it('saves rename-source in Favorites aside and ignores events from other contexts', function () {
    $source = createRenameableSource($this->user, 'Original Favorite', ['is_favorite' => true]);

    $component = Livewire::test(Favorites::class)
        ->assertSee('Original Favorite');

    // Mismatched context must be ignored
    $component
        ->dispatch('rename-source', sourceId: $source->id, newName: 'Wrong Context Name', context: 'watchlist')
        ->assertSee('Original Favorite')
        ->assertDontSee('Wrong Context Name');

    expect(
        UserSourceSetting::where('user_id', $this->user->id)
            ->where('source_id', $source->id)
            ->value('custom_name')
    )->toBeNull();

    // Matching 'favorites' context persists custom_name and updates the rendered list
    $component
        ->dispatch('rename-source', sourceId: $source->id, newName: 'Renamed Favorite', context: 'favorites')
        ->assertSee('>Renamed Favorite</span>', escape: false)
        ->assertDontSee('>Original Favorite</span>', escape: false);

    expect(
        UserSourceSetting::where('user_id', $this->user->id)
            ->where('source_id', $source->id)
            ->value('custom_name')
    )->toBe('Renamed Favorite');
});

it('saves rename-source in Watchlist aside and ignores events from other contexts', function () {
    $source = createRenameableSource($this->user, 'Original Watched', ['watchlist_type' => 'all']);

    $component = Livewire::test(Favorites::class, ['sourceType' => 'watchlist'])
        ->assertSee('Original Watched');

    // Mismatched context must be ignored
    $component
        ->dispatch('rename-source', sourceId: $source->id, newName: 'Wrong Context Name', context: 'favorites')
        ->assertSee('>Original Watched</span>', escape: false)
        ->assertDontSee('>Wrong Context Name</span>', escape: false);

    expect(
        UserSourceSetting::where('user_id', $this->user->id)
            ->where('source_id', $source->id)
            ->value('custom_name')
    )->toBeNull();

    // Matching 'watchlist' context persists custom_name and updates the rendered list
    $component
        ->dispatch('rename-source', sourceId: $source->id, newName: 'Renamed Watched', context: 'watchlist')
        ->assertSee('>Renamed Watched</span>', escape: false)
        ->assertDontSee('>Original Watched</span>', escape: false);

    expect(
        UserSourceSetting::where('user_id', $this->user->id)
            ->where('source_id', $source->id)
            ->value('custom_name')
    )->toBe('Renamed Watched');
});

it('saves rename-source in Recent widget and ignores events from other contexts', function () {
    $source = createRenameableSource(
        $this->user,
        'Original Recent',
        ['is_favorite' => false],
        [],
        ['engaged_at' => now()->subMinutes(5), 'read_at' => now()->subMinutes(5)],
    );

    $component = Livewire::test(Recent::class)
        ->assertSee('>Original Recent</span>', escape: false);

    // Mismatched context (and empty context) must be ignored
    $component
        ->dispatch('rename-source', sourceId: $source->id, newName: 'Wrong Context Name', context: 'favorites')
        ->dispatch('rename-source', sourceId: $source->id, newName: 'Empty Context Name', context: null)
        ->assertSee('>Original Recent</span>', escape: false)
        ->assertDontSee('>Wrong Context Name</span>', escape: false)
        ->assertDontSee('>Empty Context Name</span>', escape: false);

    expect(
        UserSourceSetting::where('user_id', $this->user->id)
            ->where('source_id', $source->id)
            ->value('custom_name')
    )->toBeNull();

    // Matching 'recent' context persists custom_name and updates the rendered list
    $component
        ->dispatch('rename-source', sourceId: $source->id, newName: 'Renamed Recent', context: 'recent')
        ->assertSee('>Renamed Recent</span>', escape: false)
        ->assertDontSee('>Original Recent</span>', escape: false);

    expect(
        UserSourceSetting::where('user_id', $this->user->id)
            ->where('source_id', $source->id)
            ->value('custom_name')
    )->toBe('Renamed Recent');
});

it('saves rename-source in Custom Topics widget and ignores events from other contexts', function () {
    $source = createRenameableSource(
        $this->user,
        'Original Topic Feed',
        ['is_favorite' => false],
        ['topic' => 'design', 'purpose' => null, 'status_tagging' => Source::STATUS_SUCCESS],
    );

    $component = Livewire::test(Custom::class, ['topics' => ['design']])
        ->assertSee('>Original Topic Feed</span>', escape: false);

    // Mismatched context (and empty context) must be ignored
    $component
        ->dispatch('rename-source', sourceId: $source->id, newName: 'Wrong Context Name', context: 'recent')
        ->dispatch('rename-source', sourceId: $source->id, newName: 'Empty Context Name', context: null)
        ->assertSee('>Original Topic Feed</span>', escape: false)
        ->assertDontSee('>Wrong Context Name</span>', escape: false)
        ->assertDontSee('>Empty Context Name</span>', escape: false);

    expect(
        UserSourceSetting::where('user_id', $this->user->id)
            ->where('source_id', $source->id)
            ->value('custom_name')
    )->toBeNull();

    // Matching 'topics' context persists custom_name and updates the rendered list
    $component
        ->dispatch('rename-source', sourceId: $source->id, newName: 'Renamed Topic Feed', context: 'topics')
        ->assertSee('>Renamed Topic Feed</span>', escape: false)
        ->assertDontSee('>Original Topic Feed</span>', escape: false);

    expect(
        UserSourceSetting::where('user_id', $this->user->id)
            ->where('source_id', $source->id)
            ->value('custom_name')
    )->toBe('Renamed Topic Feed');
});

it('processes a rename-source event only in the matching component context across Favorites, Watchlist, Recent and Custom', function (string $targetContext) {
    $source = createRenameableSource(
        $this->user,
        'Shared Source',
        ['is_favorite' => true, 'watchlist_type' => 'all'],
        ['topic' => 'design', 'purpose' => null, 'status_tagging' => Source::STATUS_SUCCESS],
        ['engaged_at' => now()->subMinutes(5), 'read_at' => now()->subMinutes(5)],
    );

    $favorites = Livewire::test(Favorites::class);
    $watchlist = Livewire::test(Favorites::class, ['sourceType' => 'watchlist']);
    $recent = Livewire::test(Recent::class);
    $custom = Livewire::test(Custom::class, ['topics' => ['design']]);

    $components = [
        'favorites' => $favorites,
        'watchlist' => $watchlist,
        'recent' => $recent,
        'topics' => $custom,
    ];

    foreach ($components as $context => $component) {
        $component->dispatch('rename-source', sourceId: $source->id, newName: 'Renamed Once', context: $targetContext);

        if ($context === $targetContext) {
            $component->assertDispatched('source-updated', $targetContext);
        } else {
            $component->assertNotDispatched('source-updated');
        }
    }

    expect(
        UserSourceSetting::where('user_id', $this->user->id)
            ->where('source_id', $source->id)
            ->value('custom_name')
    )->toBe('Renamed Once');
})->with(['favorites', 'watchlist', 'recent', 'topics']);

it('rejects empty name and too long name in rename-source and dispatches rename-failed', function () {
    $source = createRenameableSource($this->user, 'Original Name', ['is_favorite' => true]);

    $component = Livewire::test(Favorites::class);

    // 1. Empty name is rejected
    $component
        ->dispatch('rename-source', sourceId: $source->id, newName: '', context: 'favorites')
        ->assertDispatched('rename-failed');

    expect(
        UserSourceSetting::where('user_id', $this->user->id)
            ->where('source_id', $source->id)
            ->value('custom_name')
    )->toBeNull();

    // 2. Too long name (> 100 chars) is rejected
    $tooLongName = str_repeat('a', 101);
    $component
        ->dispatch('rename-source', sourceId: $source->id, newName: $tooLongName, context: 'favorites')
        ->assertDispatched('rename-failed');

    expect(
        UserSourceSetting::where('user_id', $this->user->id)
            ->where('source_id', $source->id)
            ->value('custom_name')
    )->toBeNull();

    // 3. Valid name is saved
    $component
        ->dispatch('rename-source', sourceId: $source->id, newName: 'Valid New Name', context: 'favorites');

    expect(
        UserSourceSetting::where('user_id', $this->user->id)
            ->where('source_id', $source->id)
            ->value('custom_name')
    )->toBe('Valid New Name');
});

it('rejects empty name and too long name in HandlesSourceRename and dispatches rename-failed', function () {
    $source = createRenameableSource($this->user, 'Original Concern Name', ['is_favorite' => true]);

    $dummyComponent = new class extends Component
    {
        use HandlesSourceRename;

        public int $userId;

        public function render()
        {
            return '<div></div>';
        }
    };

    $component = Livewire::test($dummyComponent::class)
        ->set('userId', $this->user->id);

    // 1. Empty name rejected
    $component->call('renameSource', $source->id, '');

    expect(
        UserSourceSetting::where('user_id', $this->user->id)
            ->where('source_id', $source->id)
            ->value('custom_name')
    )->toBeNull();

    $component->assertDispatched('rename-failed');

    // 2. Too long name rejected
    $tooLongName = str_repeat('b', 101);
    $component->call('renameSource', $source->id, $tooLongName);

    expect(
        UserSourceSetting::where('user_id', $this->user->id)
            ->where('source_id', $source->id)
            ->value('custom_name')
    )->toBeNull();

    $component->assertDispatched('rename-failed');

    // 3. Valid name saved
    $component->call('renameSource', $source->id, 'Valid Concern Name');

    expect(
        UserSourceSetting::where('user_id', $this->user->id)
            ->where('source_id', $source->id)
            ->value('custom_name')
    )->toBe('Valid Concern Name');

    $component->assertDispatched('editable-item-renamed');
});
