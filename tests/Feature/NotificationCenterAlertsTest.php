<?php

use App\Livewire\NotificationCenter;
use App\Models\GoogleToken;
use App\Models\User;
use App\Services\NotificationService;
use Livewire\Livewire;

function notifySyncFailed(User $user): void
{
    app(NotificationService::class)->notify(
        userId: $user->id,
        type: 'integration.gmail.sync.failed',
        message: 'Gmail Sync Failed',
        dedupKey: 'gmail_sync_failed_'.$user->id,
        displayMode: 'alert',
        isDismissible: true
    );
}

function alertTypes(User $user): array
{
    return collect(Livewire::actingAs($user)->test(NotificationCenter::class)->get('alerts'))
        ->pluck('type')
        ->all();
}

it('hides the sync failure alert while the expired-connection alert is shown', function () {
    $user = User::factory()->create();
    GoogleToken::factory()->create(['user_id' => $user->id, 'reconnect_required' => true]);
    notifySyncFailed($user);

    expect(alertTypes($user))
        ->toContain('integration.action_required')
        ->not->toContain('integration.gmail.sync.failed');
});

it('shows the sync failure alert when the Google connection is fine', function () {
    $user = User::factory()->create();
    GoogleToken::factory()->create(['user_id' => $user->id]);
    notifySyncFailed($user);

    expect(alertTypes($user))
        ->toContain('integration.gmail.sync.failed')
        ->not->toContain('integration.action_required');
});
