<?php

declare(strict_types=1);

use App\Jobs\ClassifySourceJob;
use App\Models\Source;
use App\Models\User;
use App\Models\UserSourceSetting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;

uses(RefreshDatabase::class);

/**
 * The subscription row is where both classification conditions meet: the source
 * is shared, while opt-in is personal. Triggering only on source creation
 * missed the case where an opted-in user starts following an existing,
 * untagged source added by someone else.
 *
 * This file must NOT use Event::fake(): the observer runs on Eloquent model
 * events, which Event::fake() swallows, causing tests to silently report no
 * dispatch. For the same reason, these cases cannot live in job test files
 * that use Event::fake().
 */
beforeEach(function () {
    Bus::fake();
});

function subscribe(User $user, Source $source): void
{
    UserSourceSetting::create([
        'user_id' => $user->id,
        'source_id' => $source->id,
        'status' => 'active',
    ]);
}

function enrichedSource(array $attributes = []): Source
{
    return Source::factory()->create(array_merge([
        'status_meta' => Source::STATUS_SUCCESS,
        'status_tagging' => Source::STATUS_PENDING,
    ], $attributes));
}

it('classifies a source that an opted-in user starts following', function () {
    $user = User::factory()->create(['preferences' => ['auto_tagging' => true]]);
    $source = enrichedSource();

    subscribe($user, $source);

    Bus::assertDispatched(
        ClassifySourceJob::class,
        fn (ClassifySourceJob $job) => $job->sourceId === $source->id
            && $job->triggeredByUserId === $user->id
    );
});

it('sends nothing for a follower who has not opted in', function () {
    $user = User::factory()->create(['preferences' => []]);

    subscribe($user, enrichedSource());

    Bus::assertNotDispatched(ClassifySourceJob::class);
});

it('leaves a source that already carries labels alone', function () {
    $user = User::factory()->create(['preferences' => ['auto_tagging' => true]]);

    subscribe($user, enrichedSource([
        'status_tagging' => Source::STATUS_SUCCESS,
        'topic' => 'design',
    ]));

    Bus::assertNotDispatched(ClassifySourceJob::class);
});

/*
 * On a new source, the subscription row is created before the description is
 * fetched. Dispatching from here would classify by name alone and cause the
 * meta path to skip its richer classification as "already tagged".
 */
it('leaves a brand new source to the path that fetches its description first', function () {
    $user = User::factory()->create(['preferences' => ['auto_tagging' => true]]);

    subscribe($user, enrichedSource(['status_meta' => Source::STATUS_PENDING]));

    Bus::assertNotDispatched(ClassifySourceJob::class);
});
