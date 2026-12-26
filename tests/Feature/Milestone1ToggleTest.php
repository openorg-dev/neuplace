<?php

namespace Tests\Feature;

use App\Livewire\GlobalDisableHandler;
use App\Livewire\GlobalFavoriteHandler;
use App\Livewire\GlobalSaveHandler;
use App\Livewire\GlobalWatchlistHandler;
use App\Models\ExtractedEmail;
use App\Models\Source;
use App\Models\User;
use App\Models\UserSourceSetting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

class Milestone1ToggleTest extends TestCase
{
    use RefreshDatabase;

    public function test_global_favorite_handler_toggles_favorite_successfully(): void
    {
        $user = User::factory()->create();
        $source = Source::factory()->create();

        // Create user source setting
        UserSourceSetting::create([
            'user_id' => $user->id,
            'source_id' => $source->id,
            'status' => 'active',
            'is_favorite' => false,
        ]);

        $this->actingAs($user);

        Livewire::test(GlobalFavoriteHandler::class)
            ->dispatch('toggle-favorite', sourceId: $source->id)
            ->assertDispatched('favorite-toggled', sourceId: $source->id, isFavorite: true)
            ->assertDispatched('business.list.status.changed', action: 'items_favorite_toggled', ids: [$source->id], data: ['isFavorite' => true])
            ->assertNotDispatched('toast-created');

        // Verify the database record has been updated
        $this->assertTrue(UserSourceSetting::where('user_id', $user->id)->where('source_id', $source->id)->first()->is_favorite);
    }

    public function test_global_favorite_handler_dispatches_failure_event_on_failure(): void
    {
        $user = User::factory()->create();
        $source = Source::factory()->create();
        // Do NOT create UserSourceSetting record, which will cause toggleFavorite to fail

        $this->actingAs($user);

        Livewire::test(GlobalFavoriteHandler::class)
            ->dispatch('toggle-favorite', sourceId: $source->id)
            ->assertDispatched('favorite-toggle-failed', sourceId: $source->id)
            ->assertDispatched('toast-created');
    }

    public function test_global_watchlist_handler_toggles_watchlist_successfully(): void
    {
        $user = User::factory()->create();
        $source = Source::factory()->create();

        // Create user source setting
        UserSourceSetting::create([
            'user_id' => $user->id,
            'source_id' => $source->id,
            'status' => 'active',
            'watchlist_type' => null,
        ]);

        $this->actingAs($user);

        Livewire::test(GlobalWatchlistHandler::class)
            ->dispatch('toggle-watchlist', sourceId: $source->id)
            ->assertDispatched('watchlist-toggled', sourceId: $source->id, isWatchlistActive: true)
            ->assertDispatched('business.list.status.changed', action: 'items_watchlist_toggled', ids: [$source->id], data: ['isWatchlistActive' => true])
            ->assertNotDispatched('toast-created');

        // Verify the database record has been updated
        $this->assertEquals('all', UserSourceSetting::where('user_id', $user->id)->where('source_id', $source->id)->first()->watchlist_type);
    }

    public function test_global_watchlist_handler_dispatches_failure_event_on_failure(): void
    {
        $user = User::factory()->create();
        $source = Source::factory()->create();
        // Do NOT create UserSourceSetting record

        $this->actingAs($user);

        Livewire::test(GlobalWatchlistHandler::class)
            ->dispatch('toggle-watchlist', sourceId: $source->id)
            ->assertDispatched('watchlist-toggle-failed', sourceId: $source->id)
            ->assertDispatched('toast-created');
    }

    public function test_global_save_handler_toggles_save_without_success_toast(): void
    {
        $user = User::factory()->create();
        $source = Source::factory()->create();
        $email = ExtractedEmail::factory()->create([
            'user_id' => $user->id,
            'source_id' => $source->id,
            'saved_at' => null,
        ]);

        $this->actingAs($user);

        Livewire::test(GlobalSaveHandler::class)
            ->dispatch('toggle-save', updateId: $email->id)
            ->assertDispatched('business.update.status.changed', action: 'items_save_toggled', ids: [$email->id], data: ['isSaved' => true])
            ->assertNotDispatched('toast-created');

        $this->assertNotNull($email->fresh()->saved_at);
    }

    public function test_global_save_handler_dispatches_failure_event_and_toast_on_failure(): void
    {
        $user = User::factory()->create();
        $otherEmail = ExtractedEmail::factory()->create([
            'user_id' => User::factory()->create()->id,
        ]);

        $this->actingAs($user);

        Livewire::test(GlobalSaveHandler::class)
            ->dispatch('toggle-save', updateId: $otherEmail->id)
            ->assertDispatched('save-toggle-failed', updateId: $otherEmail->id)
            ->assertDispatched('toast-created');
    }

    public function test_global_disable_handler_toggles_disable_without_success_toast(): void
    {
        DB::statement('PRAGMA ignore_check_constraints = 1;');

        $user = User::factory()->create([
            'preferences' => ['has_seen_disable_modal' => true],
        ]);
        $source = Source::factory()->create();
        UserSourceSetting::create([
            'user_id' => $user->id,
            'source_id' => $source->id,
            'status' => 'active',
        ]);

        $this->actingAs($user);

        Livewire::test(GlobalDisableHandler::class)
            ->dispatch('toggle-disable', sourceId: $source->id)
            ->assertDispatched('disable-toggled', sourceId: $source->id, isDisabled: true)
            ->assertDispatched('business.list.status.changed', action: 'items_mute_toggled', ids: [$source->id], data: ['isSourceDisabled' => true])
            ->assertNotDispatched('toast-created');

        $this->assertSame('disabled', UserSourceSetting::where('user_id', $user->id)->where('source_id', $source->id)->first()->status);
    }

    public function test_global_disable_handler_dispatches_failure_event_and_toast_on_failure(): void
    {
        $user = User::factory()->create([
            'preferences' => ['has_seen_disable_modal' => true],
        ]);
        $source = Source::factory()->create();
        // Do NOT create UserSourceSetting record

        $this->actingAs($user);

        Livewire::test(GlobalDisableHandler::class)
            ->dispatch('toggle-disable', sourceId: $source->id)
            ->assertDispatched('disable-toggle-failed', sourceId: $source->id)
            ->assertDispatched('toast-created');
    }
}
