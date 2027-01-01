<?php

use App\Livewire\NotificationCenter;
use App\Livewire\ToastCenter;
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

it('shows notices in the toast stack with the toast surface, and removes them on Got it', function () {
    $user = User::factory()->create();
    $surface = 'shadow-xl backdrop-blur-xl border border-white/5';

    $notice = app(NotificationService::class)->notify(
        userId: $user->id,
        type: 'integration.youtube.import.completed',
        message: 'YouTube synced',
        meta: ['description' => 'We found no subscriptions.'],
        displayMode: 'notice',
        isDismissible: true,
    );

    $component = Livewire::actingAs($user)->test(NotificationCenter::class)
        ->assertSeeHtml('x-teleport="#notice-stack"')
        ->assertSeeHtml($surface)
        ->assertSeeHtml('bg-green-400/25')
        ->assertSee('We found no subscriptions.')
        ->assertSee('Got it');

    $toast = view('components.notifications.toast', ['toast' => [
        'id' => 1, 'message' => 'Saved', 'ui_config' => ['style' => 'success', 'icon' => 'check-circle-fill'],
    ]])->render();
    expect($toast)->toContain($surface)->toContain('bg-green-400/25')->toContain('dismissToast(1)');

    Livewire::actingAs($user)->test(ToastCenter::class)->assertSeeHtml('id="notice-stack"');

    $component->call('dismiss', $notice->id)->assertDontSee('YouTube synced');
});

it('shows a notice with its action button and plain text only', function () {
    $user = User::factory()->create();

    app(NotificationService::class)->notify(
        userId: $user->id,
        type: 'integration.sync.error',
        message: 'Failed to synchronize gmail',
        meta: ['description' => '<img src=x onerror=alert(1)>'],
        actionText: 'Open settings',
        actionUrl: '/settings/integrations',
        displayMode: 'notice',
        isDismissible: true,
    );

    Livewire::actingAs($user)->test(NotificationCenter::class)
        ->assertSee('Failed to synchronize gmail')
        ->assertSee('Open settings')
        ->assertSee('Got it')
        ->assertSee('<img src=x onerror=alert(1)>')
        ->assertDontSeeHtml('<img src=x');
});
