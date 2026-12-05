<?php

declare(strict_types=1);

use App\Enums\SourceOrigin;
use App\Jobs\RemoveYouTubeSources;
use App\Models\ExtractedEmail;
use App\Models\Integration;
use App\Models\Source;
use App\Models\User;
use App\Models\UserSourceSetting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->user = User::factory()->create();
});

it('pauses youtube integration without dispatching remove job when mode is pause', function () {
    Queue::fake();

    $integration = Integration::create([
        'user_id' => $this->user->id,
        'provider' => 'youtube',
        'phase' => Integration::PHASE_DONE,
    ]);

    $source = Source::factory()->create([
        'origin' => SourceOrigin::YouTube,
    ]);

    UserSourceSetting::create([
        'user_id' => $this->user->id,
        'source_id' => $source->id,
        'status' => 'inactive',
    ]);

    $response = $this->actingAs($this->user)
        ->from('/settings/integrations')
        ->post(route('integration.pause', ['provider' => 'youtube']), [
            'mode' => 'pause',
        ]);

    $response->assertRedirect('/settings/integrations');
    expect($integration->fresh()->phase)->toBe(Integration::PHASE_PAUSED);
    Queue::assertNotPushed(RemoveYouTubeSources::class);

    expect(UserSourceSetting::where('user_id', $this->user->id)
        ->where('source_id', $source->id)
        ->exists())->toBeTrue();
});

it('defaults to pause mode when mode parameter is omitted', function () {
    Queue::fake();

    $integration = Integration::create([
        'user_id' => $this->user->id,
        'provider' => 'youtube',
        'phase' => Integration::PHASE_DONE,
    ]);

    $response = $this->actingAs($this->user)
        ->from('/settings/integrations')
        ->post(route('integration.pause', ['provider' => 'youtube']));

    $response->assertRedirect('/settings/integrations');
    expect($integration->fresh()->phase)->toBe(Integration::PHASE_PAUSED);
    Queue::assertNotPushed(RemoveYouTubeSources::class);
});

it('dispatches remove job when mode is remove for youtube', function () {
    Queue::fake();

    $integration = Integration::create([
        'user_id' => $this->user->id,
        'provider' => 'youtube',
        'phase' => Integration::PHASE_DONE,
    ]);

    $response = $this->actingAs($this->user)
        ->from('/settings/integrations')
        ->post(route('integration.pause', ['provider' => 'youtube']), [
            'mode' => 'remove',
        ]);

    $response->assertRedirect('/settings/integrations');
    expect($integration->fresh()->phase)->toBe(Integration::PHASE_PAUSED);

    Queue::assertPushed(RemoveYouTubeSources::class, function (RemoveYouTubeSources $job) {
        return $job->userId === $this->user->id;
    });
});

it('does not dispatch remove job when mode is remove for gmail', function () {
    Queue::fake();

    $integration = Integration::create([
        'user_id' => $this->user->id,
        'provider' => 'gmail',
        'phase' => Integration::PHASE_DONE,
    ]);

    $response = $this->actingAs($this->user)
        ->from('/settings/integrations')
        ->post(route('integration.pause', ['provider' => 'gmail']), [
            'mode' => 'remove',
        ]);

    $response->assertRedirect('/settings/integrations');
    expect($integration->fresh()->phase)->toBe(Integration::PHASE_PAUSED);
    Queue::assertNotPushed(RemoveYouTubeSources::class);
});

it('removes only this user youtube sources and emails while keeping source and other users intact', function () {
    $otherUser = User::factory()->create();

    $ytSource = Source::factory()->create([
        'origin' => SourceOrigin::YouTube,
    ]);

    $nonYtSource = Source::factory()->create([
        'origin' => SourceOrigin::Manual,
    ]);

    // Current user YouTube setting and emails
    UserSourceSetting::create([
        'user_id' => $this->user->id,
        'source_id' => $ytSource->id,
        'status' => 'inactive',
    ]);
    ExtractedEmail::factory()->create([
        'user_id' => $this->user->id,
        'source_id' => $ytSource->id,
    ]);

    // Current user Non-YouTube setting and emails
    UserSourceSetting::create([
        'user_id' => $this->user->id,
        'source_id' => $nonYtSource->id,
        'status' => 'active',
    ]);
    ExtractedEmail::factory()->create([
        'user_id' => $this->user->id,
        'source_id' => $nonYtSource->id,
    ]);

    // Other user YouTube setting and emails
    UserSourceSetting::create([
        'user_id' => $otherUser->id,
        'source_id' => $ytSource->id,
        'status' => 'inactive',
    ]);
    ExtractedEmail::factory()->create([
        'user_id' => $otherUser->id,
        'source_id' => $ytSource->id,
    ]);

    // Run job synchronously
    RemoveYouTubeSources::dispatchSync($this->user->id);

    // Current user YouTube setting and emails removed
    expect(UserSourceSetting::where('user_id', $this->user->id)->where('source_id', $ytSource->id)->exists())->toBeFalse();
    expect(ExtractedEmail::where('user_id', $this->user->id)->where('source_id', $ytSource->id)->exists())->toBeFalse();

    // Another user keeps setting and emails
    expect(UserSourceSetting::where('user_id', $otherUser->id)->where('source_id', $ytSource->id)->exists())->toBeTrue();
    expect(ExtractedEmail::where('user_id', $otherUser->id)->where('source_id', $ytSource->id)->exists())->toBeTrue();

    // Current user Non-YouTube source is untouched
    expect(UserSourceSetting::where('user_id', $this->user->id)->where('source_id', $nonYtSource->id)->exists())->toBeTrue();
    expect(ExtractedEmail::where('user_id', $this->user->id)->where('source_id', $nonYtSource->id)->exists())->toBeTrue();

    // Source models still exist
    expect(Source::find($ytSource->id))->not->toBeNull();
    expect(Source::find($nonYtSource->id))->not->toBeNull();
});

it('resumes a paused youtube integration without sending the user through oauth', function () {
    $integration = Integration::create([
        'user_id' => $this->user->id,
        'provider' => 'youtube',
        'phase' => Integration::PHASE_PAUSED,
    ]);

    $this->actingAs($this->user)
        ->post(route('integration.resume', ['provider' => 'youtube']))
        ->assertRedirect(route('integrations.youtube'));

    expect($integration->fresh()->phase)->toBe(Integration::PHASE_PENDING);
});

it('leaves an integration that is not paused alone on resume', function () {
    $integration = Integration::create([
        'user_id' => $this->user->id,
        'provider' => 'youtube',
        'phase' => Integration::PHASE_DONE,
    ]);

    $this->actingAs($this->user)
        ->post(route('integration.resume', ['provider' => 'youtube']));

    expect($integration->fresh()->phase)->toBe(Integration::PHASE_DONE);
});
