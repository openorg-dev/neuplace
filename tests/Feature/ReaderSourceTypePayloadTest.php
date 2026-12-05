<?php

declare(strict_types=1);

use App\Livewire\Sources\ViewerList;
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
});

it('sends the source type and origin when an update opens from the source page', function () {
    $source = Source::factory()->create(['source_type' => 'rss', 'origin' => 'youtube']);
    UserSourceSetting::create([
        'user_id' => $this->user->id,
        'source_id' => $source->id,
        'status' => 'active',
    ]);
    $update = ExtractedEmail::factory()->create([
        'user_id' => $this->user->id,
        'source_id' => $source->id,
    ]);

    Livewire::test(ViewerList::class, ['sourceId' => $source->id])
        ->call('selectListItem', $update->id)
        ->assertDispatched('ui.stack.push', function (string $event, array $params): bool {
            $layerSource = ($params[0] ?? [])['source'] ?? [];

            return ($layerSource['source_type'] ?? null) === 'rss'
                && ($layerSource['origin'] ?? null) === 'youtube';
        });
});
