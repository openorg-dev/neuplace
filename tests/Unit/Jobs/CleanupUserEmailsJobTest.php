<?php

use App\Jobs\CleanupUserEmailsJob;
use App\Models\ExtractedEmail;
use App\Models\User;
use App\Services\EntitlementService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;

uses(RefreshDatabase::class);

it('respects db retention for active user', function () {
    $user = User::factory()->create([
        'created_at' => Carbon::now()->subDays(40),
        'retention_settings' => ['updates' => 30],
    ]);

    $entitlementService = Mockery::mock(EntitlementService::class);
    $entitlementService->shouldReceive('canUseAutoReadUpdates')->andReturn(true);
    $entitlementService->shouldReceive('retentionLimit')->with($user, 30)->andReturn(30);
    $entitlementService->shouldReceive('retentionLimit')->andReturn(30);
    app()->instance(EntitlementService::class, $entitlementService);

    $oldEmail = ExtractedEmail::factory()->create([
        'user_id' => $user->id,
        'created_at' => Carbon::now()->subDays(31),
        'read_at' => null,
        'saved_at' => null,
    ]);

    $recentEmail = ExtractedEmail::factory()->create([
        'user_id' => $user->id,
        'created_at' => Carbon::now()->subDays(25),
        'read_at' => null,
        'saved_at' => null,
    ]);

    $job = new CleanupUserEmailsJob($user);
    $job->handle();

    expect(ExtractedEmail::where('id', $oldEmail->id)->exists())->toBeFalse();
    expect(ExtractedEmail::where('id', $recentEmail->id)->exists())->toBeTrue();
});

it('deletes nothing for updates and read when retention is 0 (never) for a pro user', function () {
    // Within the 30-day trial window, so retention 0 is honoured as "Never".
    $user = User::factory()->create([
        'created_at' => Carbon::now()->subDays(5),
        'retention_settings' => ['updates' => 0, 'read' => 0],
    ]);

    $oldUnread = ExtractedEmail::factory()->create([
        'user_id' => $user->id,
        'created_at' => Carbon::now()->subDays(100),
        'read_at' => null,
        'saved_at' => null,
    ]);

    $oldRead = ExtractedEmail::factory()->create([
        'user_id' => $user->id,
        'created_at' => Carbon::now()->subDays(100),
        'read_at' => Carbon::now()->subDays(90),
        'saved_at' => null,
    ]);

    (new CleanupUserEmailsJob($user))->handle();

    expect(ExtractedEmail::where('id', $oldUnread->id)->exists())->toBeTrue();
    expect(ExtractedEmail::where('id', $oldRead->id)->exists())->toBeTrue();
});

it('only cleans read emails when updates is 0 (never) and read is 30 for a pro user', function () {
    $user = User::factory()->create([
        'created_at' => Carbon::now()->subDays(5),
        'retention_settings' => ['updates' => 0, 'read' => 30],
    ]);

    $oldUnread = ExtractedEmail::factory()->create([
        'user_id' => $user->id,
        'created_at' => Carbon::now()->subDays(100),
        'read_at' => null,
        'saved_at' => null,
    ]);

    $oldRead = ExtractedEmail::factory()->create([
        'user_id' => $user->id,
        'created_at' => Carbon::now()->subDays(100),
        'read_at' => Carbon::now()->subDays(40),
        'saved_at' => null,
    ]);

    $recentRead = ExtractedEmail::factory()->create([
        'user_id' => $user->id,
        'created_at' => Carbon::now()->subDays(100),
        'read_at' => Carbon::now()->subDays(10),
        'saved_at' => null,
    ]);

    (new CleanupUserEmailsJob($user))->handle();

    expect(ExtractedEmail::where('id', $oldUnread->id)->exists())->toBeTrue();
    expect(ExtractedEmail::where('id', $oldRead->id)->exists())->toBeFalse();
    expect(ExtractedEmail::where('id', $recentRead->id)->exists())->toBeTrue();
});
