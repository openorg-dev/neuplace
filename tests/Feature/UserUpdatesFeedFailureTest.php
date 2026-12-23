<?php

declare(strict_types=1);

use App\Contracts\UpdateQueryService;
use App\Livewire\UserUpdates;
use App\Models\ExtractedEmail;
use App\Models\User;
use App\Models\UserNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

it('handles feed query failure with a quiet error state and user notification', function () {
    $user = User::factory()->create();

    $mockQueryService = Mockery::mock(UpdateQueryService::class);
    $mockQueryService->shouldReceive('getUnreadCount')
        ->with($user->id)
        ->andReturn(0);
    $mockQueryService->shouldReceive('getSpotlightUnreadCount')
        ->with($user->id)
        ->andReturn(0);
    $mockQueryService->shouldReceive('getUnreadWeeklyDelta')
        ->with($user->id)
        ->andReturn(null);
    $mockQueryService->shouldReceive('forMode')
        ->andThrow(new \RuntimeException('Database connection lost'));

    app()->instance(UpdateQueryService::class, $mockQueryService);

    Livewire::actingAs($user)
        ->test(UserUpdates::class)
        ->assertSet('hasError', true)
        ->assertSee('Your feed could not be loaded.')
        ->assertSee('Try again')
        ->assertDontSee('Your feed is empty');

    $notification = UserNotification::where('user_id', $user->id)->first();
    expect($notification)->not->toBeNull()
        ->and($notification->message)->toBe('Your feed could not be loaded. Please try again.');
});

it('clears error state when retrying via loadData', function () {
    $user = User::factory()->create();

    $mockQueryService = Mockery::mock(UpdateQueryService::class);
    $mockQueryService->shouldReceive('getUnreadCount')
        ->with($user->id)
        ->andReturn(0);
    $mockQueryService->shouldReceive('getSpotlightUnreadCount')
        ->with($user->id)
        ->andReturn(0);
    $mockQueryService->shouldReceive('getUnreadWeeklyDelta')
        ->with($user->id)
        ->andReturn(null);
    $mockQueryService->shouldReceive('forMode')
        ->once()
        ->andThrow(new \RuntimeException('Database connection lost'));
    $mockQueryService->shouldReceive('forMode')
        ->andReturn(ExtractedEmail::whereRaw('1=0'));

    app()->instance(UpdateQueryService::class, $mockQueryService);

    $component = Livewire::actingAs($user)
        ->test(UserUpdates::class)
        ->assertSet('hasError', true)
        ->assertSee('Your feed could not be loaded.');

    $component->call('loadData')
        ->assertSet('hasError', false)
        ->assertDontSee('Your feed could not be loaded.')
        ->assertSee('Your feed is empty');
});
