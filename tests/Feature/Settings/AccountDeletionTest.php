<?php

use App\Mail\AccountDeletedConfirmation;
use App\Models\ExtractedEmail;
use App\Models\Favorite;
use App\Models\GoogleToken;
use App\Models\Source;
use App\Models\User;
use App\Models\UserSourceSetting;
use App\Services\AccountDeletionService;
use Google\Client as GoogleClient;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Mail::fake();
    Storage::fake('public');

    $this->google = Mockery::mock(GoogleClient::class)->shouldIgnoreMissing();
    app()->instance(GoogleClient::class, $this->google);
});

function deletionFollow(User $user, Source $source): void
{
    UserSourceSetting::factory()->create(['user_id' => $user->id, 'source_id' => $source->id]);
}

it('revokes the Google grant before deleting the account', function () {
    $user = User::factory()->create();
    GoogleToken::factory()->create(['user_id' => $user->id, 'refresh_token' => 'refresh-123']);

    $this->google->shouldReceive('revokeToken')->once()->with('refresh-123')->andReturn(true);

    app(AccountDeletionService::class)->delete($user);

    expect(User::find($user->id))->toBeNull()
        ->and(GoogleToken::where('user_id', $user->id)->exists())->toBeFalse();
    Mail::assertQueued(AccountDeletedConfirmation::class);
});

it('still deletes the account when Google cannot be reached', function () {
    Log::spy();
    $user = User::factory()->create();
    GoogleToken::factory()->create(['user_id' => $user->id, 'refresh_token' => 'refresh-123']);

    $this->google->shouldReceive('revokeToken')->andThrow(new RuntimeException('network down'));

    app(AccountDeletionService::class)->delete($user);

    expect(User::find($user->id))->toBeNull();
    Log::shouldHaveReceived('error')->withArgs(fn ($message) => str_contains($message, 'network down'));
});

it('deletes sources nobody else follows, with their stored icon', function () {
    $user = User::factory()->create();
    $orphan = Source::factory()->create();
    deletionFollow($user, $orphan);
    Storage::disk('public')->put("source-icons/{$orphan->id}.jpg", 'img');

    app(AccountDeletionService::class)->delete($user);

    expect(Source::find($orphan->id))->toBeNull();
    Storage::disk('public')->assertMissing("source-icons/{$orphan->id}.jpg");
});

it('keeps sources that another user still follows or has messages from', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();

    $shared = Source::factory()->create();
    deletionFollow($user, $shared);
    deletionFollow($other, $shared);

    $unfollowedWithMessages = Source::factory()->create();
    deletionFollow($user, $unfollowedWithMessages);
    ExtractedEmail::factory()->create(['user_id' => $other->id, 'source_id' => $unfollowedWithMessages->id]);

    app(AccountDeletionService::class)->delete($user);

    expect(Source::find($shared->id))->not->toBeNull()
        ->and(Source::find($unfollowedWithMessages->id))->not->toBeNull();
});

it('prunes old orphaned sources from the command, and only counts them on a dry run', function () {
    $orphan = Source::factory()->create(['created_at' => now()->subDays(3)]);
    $fresh = Source::factory()->create();
    $followed = Source::factory()->create(['created_at' => now()->subDays(3)]);
    deletionFollow(User::factory()->create(), $followed);

    $this->artisan('sources:prune-orphans --dry-run')->expectsOutputToContain('Would delete 1')->assertSuccessful();
    expect(Source::find($orphan->id))->not->toBeNull();

    $this->artisan('sources:prune-orphans')->assertSuccessful();

    expect(Source::find($orphan->id))->toBeNull()
        ->and(Source::find($fresh->id))->not->toBeNull()
        ->and(Source::find($followed->id))->not->toBeNull();
});

it('keeps a source that another user has favorited or given feedback on', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();

    $favorited = Source::factory()->create();
    deletionFollow($user, $favorited);
    Favorite::create(['user_id' => $other->id, 'source_id' => $favorited->id]);

    $withFeedback = Source::factory()->create();
    deletionFollow($user, $withFeedback);
    DB::table('source_feedbacks')->insert([
        'user_id' => $other->id, 'source_id' => $withFeedback->id, 'tagging_status' => 'pending', 'domain_status' => 'pending', 'created_at' => now(), 'updated_at' => now(),
    ]);

    app(AccountDeletionService::class)->delete($user);

    expect(Source::find($favorited->id))->not->toBeNull()
        ->and(Source::find($withFeedback->id))->not->toBeNull();
});
