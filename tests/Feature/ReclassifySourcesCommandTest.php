<?php

declare(strict_types=1);

use App\Jobs\ClassifySourceJob;
use App\Models\Source;
use App\Models\User;
use App\Models\UserSourceSetting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;

uses(RefreshDatabase::class);

beforeEach(function () {
    Bus::fake([ClassifySourceJob::class]);
    $this->user = User::factory()->create(['preferences' => ['auto_tagging' => true]]);
});

function classifiedSourceOf(User $user, array $attributes = []): Source
{
    $source = Source::factory()->create(['status_tagging' => Source::STATUS_SUCCESS, ...$attributes]);

    UserSourceSetting::create(['user_id' => $user->id, 'source_id' => $source->id, 'status' => 'active']);

    return $source;
}

it('forces a new classification of the user\'s classified sources', function () {
    $classified = classifiedSourceOf($this->user, ['topic' => 'design']);
    classifiedSourceOf($this->user, ['status_tagging' => Source::STATUS_PENDING]);
    Source::factory()->create(['status_tagging' => Source::STATUS_SUCCESS]);

    $this->artisan('tagging:reclassify', ['--user' => $this->user->id])->assertSuccessful();

    Bus::assertDispatchedTimes(ClassifySourceJob::class, 1);
    Bus::assertDispatched(ClassifySourceJob::class, fn ($job) => $job->sourceId === $classified->id
        && $job->triggeredByUserId === $this->user->id
        && $job->force);
});

it('narrows to newsletter platform sources and to topicless ones', function () {
    $substack = classifiedSourceOf($this->user, ['primary_domain' => 'substack.com']);
    classifiedSourceOf($this->user, ['primary_domain' => 'beehiiv.com', 'topic' => 'design']);
    classifiedSourceOf($this->user, ['primary_domain' => 'example.com']);

    $this->artisan('tagging:reclassify', ['--user' => $this->user->id, '--platform' => true, '--topicless' => true])
        ->assertSuccessful();

    Bus::assertDispatchedTimes(ClassifySourceJob::class, 1);
    Bus::assertDispatched(ClassifySourceJob::class, fn ($job) => $job->sourceId === $substack->id);
});

it('only counts on a dry run', function () {
    classifiedSourceOf($this->user);

    $this->artisan('tagging:reclassify', ['--user' => $this->user->id, '--dry-run' => true])
        ->expectsOutputToContain('Would reclassify 1 sources')
        ->assertSuccessful();

    Bus::assertNotDispatched(ClassifySourceJob::class);
});

it('queues nothing for a user who has not agreed', function () {
    $user = User::factory()->create(['preferences' => []]);
    classifiedSourceOf($user);

    $this->artisan('tagging:reclassify', ['--user' => $user->id])->assertFailed();

    Bus::assertNotDispatched(ClassifySourceJob::class);
});
