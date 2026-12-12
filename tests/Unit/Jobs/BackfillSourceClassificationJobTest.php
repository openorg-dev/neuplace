<?php

declare(strict_types=1);

use App\Jobs\BackfillSourceClassificationJob;
use App\Jobs\ClassifySourceJob;
use App\Models\Source;
use App\Models\User;
use App\Models\UserSourceSetting;
use Illuminate\Support\Facades\Bus;

beforeEach(function () {
    Bus::fake([ClassifySourceJob::class]);
});

function follower(bool $optedIn = true): User
{
    return User::factory()->create(['preferences' => ['auto_tagging' => $optedIn]]);
}

function followedSource(User $user, array $attributes = []): Source
{
    $source = Source::factory()->create($attributes);

    UserSourceSetting::create([
        'user_id' => $user->id,
        'source_id' => $source->id,
        'status' => 'active',
    ]);

    return $source;
}

it('queues one classification per followed source that has no labels yet', function () {
    $user = follower();
    $first = followedSource($user);
    $second = followedSource($user);

    (new BackfillSourceClassificationJob($user->id))->handle(app(\App\Services\Ai\AiSettings::class));

    Bus::assertDispatchedTimes(ClassifySourceJob::class, 2);
    Bus::assertDispatched(ClassifySourceJob::class, fn ($job) => $job->sourceId === $first->id);
    Bus::assertDispatched(ClassifySourceJob::class, fn ($job) => $job->sourceId === $second->id);
});

it('skips sources that were already classified, labelled or not', function () {
    $user = follower();
    followedSource($user, ['topic' => 'design', 'status_tagging' => Source::STATUS_SUCCESS]);
    followedSource($user, ['status_tagging' => Source::STATUS_SUCCESS]);
    $unlabelled = followedSource($user);

    (new BackfillSourceClassificationJob($user->id))->handle(app(\App\Services\Ai\AiSettings::class));

    Bus::assertDispatchedTimes(ClassifySourceJob::class, 1);
    Bus::assertDispatched(ClassifySourceJob::class, fn ($job) => $job->sourceId === $unlabelled->id);
});

it('ignores sources the user does not follow', function () {
    $user = follower();
    followedSource($user);
    Source::factory()->create();

    (new BackfillSourceClassificationJob($user->id))->handle(app(\App\Services\Ai\AiSettings::class));

    Bus::assertDispatchedTimes(ClassifySourceJob::class, 1);
});

it('queues nothing when consent was withdrawn while it waited', function () {
    $user = follower(optedIn: false);
    followedSource($user);

    (new BackfillSourceClassificationJob($user->id))->handle(app(\App\Services\Ai\AiSettings::class));

    Bus::assertNotDispatched(ClassifySourceJob::class);
});

it('passes the triggering user along, so the job can recheck consent', function () {
    $user = follower();
    followedSource($user);

    (new BackfillSourceClassificationJob($user->id))->handle(app(\App\Services\Ai\AiSettings::class));

    Bus::assertDispatched(ClassifySourceJob::class, fn ($job) => $job->triggeredByUserId === $user->id);
});
