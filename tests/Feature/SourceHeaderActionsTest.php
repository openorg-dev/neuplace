<?php

declare(strict_types=1);

use App\Livewire\Sources\ViewerList;
use App\Models\Source;
use App\Models\User;
use App\Models\UserSourceSetting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->actingAs($this->user);
});

function headerForSource(User $user): Source
{
    $source = Source::factory()->create();

    UserSourceSetting::create([
        'user_id' => $user->id,
        'source_id' => $source->id,
        'status' => 'active',
    ]);

    return $source;
}

/*
 * Edit opens the same panel as the row pencil; the URL is built inside an Alpine
 * expression in Blade where an uncompiled directive would silently break clicks.
 */
it('offers an edit button in the source header that opens the edit panel', function () {
    config(['sources.edit_enabled' => true]);
    $source = headerForSource($this->user);

    Livewire::test(ViewerList::class, ['sourceId' => $source->id])
        ->assertSee('Edit source')
        // Js::from escapes forward slashes in the rendered markup.
        ->assertSee('sources\/'.$source->id.'\/edit', escape: false)
        ->assertDontSee('@js(', escape: false);
});

it('hides every edit trigger while Edit Source is switched off', function () {
    config(['sources.edit_enabled' => false]);
    $source = headerForSource($this->user);

    Livewire::test(ViewerList::class, ['sourceId' => $source->id])
        ->assertDontSee('openEditSource', escape: false)
        ->assertDontSee('Edit source');
});
