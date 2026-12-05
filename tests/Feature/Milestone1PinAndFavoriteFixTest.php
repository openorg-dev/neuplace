<?php

namespace Tests\Feature;

use App\Constants\ListAction;
use App\Livewire\GlobalPinHandler;
use App\Livewire\Sources\Actions\FavoriteToggle;
use App\Models\Source;
use App\Models\User;
use App\Models\UserSourceSetting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class Milestone1PinAndFavoriteFixTest extends TestCase
{
    use RefreshDatabase;

    public function test_list_action_constants_and_methods(): void
    {
        $this->assertEquals('item_muted', ListAction::ITEM_MUTED);
        $this->assertContains(ListAction::ITEMS_PIN_TOGGLED, ListAction::all());
        $this->assertEquals('Pin Toggled', ListAction::label(ListAction::ITEMS_PIN_TOGGLED));
    }

    public function test_favorite_toggle_mount_with_existing_settings_true(): void
    {
        $user = User::factory()->create();
        $source = Source::factory()->create();

        UserSourceSetting::create([
            'user_id' => $user->id,
            'source_id' => $source->id,
            'status' => 'active',
            'is_favorite' => true,
        ]);

        $this->actingAs($user);

        Livewire::test(FavoriteToggle::class, ['sourceId' => $source->id])
            ->assertSet('isFavorite', true);
    }

    public function test_favorite_toggle_mount_with_existing_settings_false(): void
    {
        $user = User::factory()->create();
        $source = Source::factory()->create();

        UserSourceSetting::create([
            'user_id' => $user->id,
            'source_id' => $source->id,
            'status' => 'active',
            'is_favorite' => false,
        ]);

        $this->actingAs($user);

        Livewire::test(FavoriteToggle::class, ['sourceId' => $source->id])
            ->assertSet('isFavorite', false);
    }

    public function test_favorite_toggle_mount_with_missing_settings(): void
    {
        $user = User::factory()->create();
        $source = Source::factory()->create();
        // Do NOT create UserSourceSetting, which will cause $sourceSettings to be null or throw

        $this->actingAs($user);

        Livewire::test(FavoriteToggle::class, ['sourceId' => $source->id])
            ->assertSet('isFavorite', false);
    }

    public function test_favorite_toggle_fails_reverts_state(): void
    {
        $user = User::factory()->create();
        $source = Source::factory()->create();

        UserSourceSetting::create([
            'user_id' => $user->id,
            'source_id' => $source->id,
            'status' => 'active',
            'is_favorite' => false,
        ]);

        $this->actingAs($user);

        $component = Livewire::test(FavoriteToggle::class, ['sourceId' => $source->id])
            ->assertSet('isFavorite', false);

        // Simulate user clicking toggle (optimistic update sets isFavorite to true)
        $component->call('toggleFavorite')
            ->assertSet('isFavorite', true);

        // Simulate global failure event dispatched from backend
        $component->dispatch('favorite-toggle-failed', sourceId: $source->id)
            ->assertSet('isFavorite', false)
            ->assertSet('isLoading', false);
    }

    public function test_global_pin_handler_with_raw_id(): void
    {
        $user = User::factory()->create();
        $source = Source::factory()->create();

        UserSourceSetting::create([
            'user_id' => $user->id,
            'source_id' => $source->id,
            'status' => 'active',
            'is_pinned' => false,
        ]);

        $this->actingAs($user);

        Livewire::test(GlobalPinHandler::class)
            ->dispatch('toggle-pin', sourceId: $source->id)
            ->assertDispatched('business.list.status.changed', action: 'items_pin_toggled', ids: [$source->id], data: ['isPinned' => true]);

        $this->assertTrue(UserSourceSetting::where('user_id', $user->id)->where('source_id', $source->id)->first()->is_pinned);
    }

    public function test_global_pin_handler_with_array_key(): void
    {
        $user = User::factory()->create();
        $source = Source::factory()->create();

        UserSourceSetting::create([
            'user_id' => $user->id,
            'source_id' => $source->id,
            'status' => 'active',
            'is_pinned' => false,
        ]);

        $this->actingAs($user);

        Livewire::test(GlobalPinHandler::class)
            ->dispatch('toggle-pin', sourceId: ['sourceId' => $source->id])
            ->assertDispatched('business.list.status.changed', action: 'items_pin_toggled', ids: [$source->id], data: ['isPinned' => true]);

        $this->assertTrue(UserSourceSetting::where('user_id', $user->id)->where('source_id', $source->id)->first()->is_pinned);
    }

    public function test_global_pin_handler_with_array_index(): void
    {
        $user = User::factory()->create();
        $source = Source::factory()->create();

        UserSourceSetting::create([
            'user_id' => $user->id,
            'source_id' => $source->id,
            'status' => 'active',
            'is_pinned' => false,
        ]);

        $this->actingAs($user);

        Livewire::test(GlobalPinHandler::class)
            ->dispatch('toggle-pin', sourceId: [$source->id])
            ->assertDispatched('business.list.status.changed', action: 'items_pin_toggled', ids: [$source->id], data: ['isPinned' => true]);

        $this->assertTrue(UserSourceSetting::where('user_id', $user->id)->where('source_id', $source->id)->first()->is_pinned);
    }

    public function test_global_pin_handler_returns_early_on_invalid_payload(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        // Test with empty array (no keys, no indexes) - should return early without throwing exception
        Livewire::test(GlobalPinHandler::class)
            ->dispatch('toggle-pin', sourceId: [])
            ->assertNotDispatched('pin-toggle-failed');

        // Test with null
        Livewire::test(GlobalPinHandler::class)
            ->dispatch('toggle-pin', sourceId: null)
            ->assertNotDispatched('pin-toggle-failed');
    }
}
