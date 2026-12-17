<?php

use App\Livewire\UserUpdates;
use App\Models\Source;
use App\Models\User;
use App\Models\UserSourceSetting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

it('prevents a non-owner from marking another user source as less', function (): void {
    $owner = User::factory()->create();
    $stranger = User::factory()->create();

    $source = Source::factory()->create(['source_name' => 'Owner Only Less Source']);
    UserSourceSetting::create([
        'user_id' => $owner->id,
        'source_id' => $source->id,
        'status' => 'active',
    ]);

    $this->actingAs($stranger);

    Livewire::test(UserUpdates::class)->call('lessFromSource', $source->id);

    expect(UserSourceSetting::where('user_id', $stranger->id)->where('source_id', $source->id)->exists())->toBeFalse()
        ->and($stranger->can('view', $source))->toBeFalse();
});

it('still lets the owner mark their own source as less', function (): void {
    $owner = User::factory()->create();
    $source = Source::factory()->create();
    $setting = UserSourceSetting::create([
        'user_id' => $owner->id,
        'source_id' => $source->id,
        'status' => 'active',
    ]);

    $this->actingAs($owner);

    Livewire::test(UserUpdates::class)->call('lessFromSource', $source->id);

    expect((float) $setting->fresh()->intelligence_weight)->toBe(0.5);
});
