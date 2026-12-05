<?php

use App\Domain\Updates\DTO\UpdateDTO;
use App\Models\ExtractedEmail;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('marks only rows flagged is_new with the enter animation class', function () {
    $user = User::factory()->create();
    $this->actingAs($user);

    [$shown, $appended] = ExtractedEmail::factory()->count(2)->create(['user_id' => $user->id])->all();

    $updates = [
        UpdateDTO::fromModel($shown, null, 'UTC', false)->toLeanArray(),
        array_merge(UpdateDTO::fromModel($appended, null, 'UTC', false)->toLeanArray(), ['is_new' => true]),
    ];

    $html = view('livewire.updates.list.index', [
        'updates' => $updates,
        'section' => 'recent',
        'timestampField' => 'sent_at',
    ])->render();

    expect($html)
        ->toMatch('/wire:key="item-wrapper-'.$appended->id.'"\s+class="infinite-row-enter"/')
        ->not->toMatch('/wire:key="item-wrapper-'.$shown->id.'"\s+class="infinite-row-enter"/');
});
