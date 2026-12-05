<?php

declare(strict_types=1);

use App\Livewire\Sources\Index;
use App\Models\Source;
use App\Models\User;
use App\Models\UserSourceSetting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    DB::statement('PRAGMA ignore_check_constraints = 1;');

    $this->user = User::factory()->create();
    $this->actingAs($this->user);
});

it('renders the reveal trigger and all four actions on source rows', function () {
    config(['sources.edit_enabled' => true]);
    $source = Source::factory()->create(['source_name' => 'Signal Weekly']);
    UserSourceSetting::create([
        'user_id' => $this->user->id,
        'source_id' => $source->id,
        'status' => 'active',
    ]);

    Livewire::test(Index::class)
        ->assertSee('Signal Weekly')
        ->assertSee('openActions()', escape: false)
        ->assertSee('toggleWatchlist()', escape: false)
        ->assertSee('toggleFavorite()', escape: false)
        ->assertSee('Edit Source')
        ->assertSee('sources\/'.$source->id.'\/edit', escape: false)
        ->assertSee('toggleDisable()', escape: false);
});

it('renders reveal-actions below md and inline actions at md-to-lg in the mobile reader header', function () {
    config(['sources.edit_enabled' => true]);
    $html = Blade::render('@include("components.viewer.partials._mobile-header")');

    expect($html)
        ->toContain('sourceListItem(')
        ->toContain('openActions()')
        ->toContain('toggleWatchlist()')
        ->toContain('toggleFavorite()')
        ->toContain('Edit Source')
        ->toContain('toggleDisable()')
        ->toContain('md:hidden')
        ->toContain('hidden md:flex');
});
