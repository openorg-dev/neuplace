<?php

declare(strict_types=1);

use App\Contracts\UpdateQueryService;
use App\Livewire\UserUpdates;
use App\Models\ExtractedEmail;
use App\Models\Source;
use App\Models\User;
use App\Models\UserSourceSetting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Once;
use Livewire\Livewire;

uses(RefreshDatabase::class);

it('computes weekly unread delta from items read before/after cutoff, received after cutoff, and trashed', function () {
    Once::flush();

    $user = User::factory()->create();
    $source = Source::factory()->create(['source_type' => 'email']);
    UserSourceSetting::create([
        'user_id' => $user->id,
        'source_id' => $source->id,
        'status' => 'active',
    ]);

    $cutoff = now()->subDays(7);

    // 1. Received before cutoff, read before cutoff -> not unread then, not unread now
    ExtractedEmail::factory()->create([
        'user_id' => $user->id,
        'source_id' => $source->id,
        'sent_at' => $cutoff->copy()->subDays(2),
        'read_at' => $cutoff->copy()->subDay(),
        'saved_at' => null,
    ]);

    // 2. Received before cutoff, read after cutoff (2 items) -> unread then, read now (-2)
    ExtractedEmail::factory()->count(2)->create([
        'user_id' => $user->id,
        'source_id' => $source->id,
        'sent_at' => $cutoff->copy()->subDays(3),
        'read_at' => $cutoff->copy()->addDays(2),
        'saved_at' => null,
    ]);

    // 3. Received before cutoff, still unread -> unread then, unread now (net 0)
    ExtractedEmail::factory()->create([
        'user_id' => $user->id,
        'source_id' => $source->id,
        'sent_at' => $cutoff->copy()->subDay(),
        'read_at' => null,
        'saved_at' => null,
    ]);

    // 4. Received after cutoff, still unread -> not in then, unread now (+1)
    ExtractedEmail::factory()->create([
        'user_id' => $user->id,
        'source_id' => $source->id,
        'sent_at' => $cutoff->copy()->addDays(3),
        'read_at' => null,
        'saved_at' => null,
    ]);

    // 5. Trashed (soft-deleted) unread item from before cutoff -> excluded from both
    ExtractedEmail::factory()->create([
        'user_id' => $user->id,
        'source_id' => $source->id,
        'sent_at' => $cutoff->copy()->subDays(4),
        'read_at' => null,
        'saved_at' => null,
        'deleted_at' => now()->subDay(),
    ]);

    // Unread then = 3 (two read after cutoff + one still unread)
    // Unread now  = 2 (one still unread from before cutoff + one received after cutoff)
    // Delta = 2 - 3 = -1 ("1 fewer than last week")
    $delta = app(UpdateQueryService::class)->getUnreadWeeklyDelta($user->id);
    expect($delta)->toBe(-1);

    // The trend lives on the Unread page; the Updates header only has an Unread button.
    Livewire::actingAs($user)
        ->test(UserUpdates::class, ['mode' => 'unread'])
        ->call('loadData')
        ->assertSeeHtml('title="1 fewer than last week"');

    Livewire::actingAs($user)
        ->test(UserUpdates::class)
        ->call('loadData')
        ->assertDontSeeHtml('than last week');
});
