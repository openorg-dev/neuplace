<?php

declare(strict_types=1);

use App\Enums\AiConnectionProblem;
use App\Enums\AiConnectionStatus;
use App\Enums\AiProvider;
use App\Jobs\ClassifySourceJob;
use App\Jobs\ProcessSourceMetaJob;
use App\Models\Source;
use App\Models\User;
use App\Services\Ai\AiConnectionHealth;
use App\Services\Ai\AiSettings;
use App\Services\Tagging\NewsletterPlatformPage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Queue\WorkerOptions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Redis;

uses(RefreshDatabase::class);

function fakeAiApiThrottle(int $blockTimes, int &$calls): void
{
    Redis::shouldReceive('throttle')
        ->with('ai-api')
        ->andReturnUsing(function () use ($blockTimes, &$calls) {
            return new class($blockTimes, $calls)
            {
                public function __construct(
                    private readonly int $blockTimes,
                    private int &$calls,
                ) {}

                public function allow(int $maxLocks): self
                {
                    return $this;
                }

                public function every(int $decay): self
                {
                    return $this;
                }

                public function then(callable $callback, ?callable $failure = null): mixed
                {
                    $this->calls++;

                    if ($this->calls <= $this->blockTimes) {
                        return $failure ? $failure() : null;
                    }

                    return $callback();
                }
            };
        });
}

function rateLimitTestGeminiOkResponse(string $topic = 'design', string $purpose = 'publication'): array
{
    return [
        'candidates' => [
            [
                'content' => [
                    'parts' => [
                        [
                            'text' => json_encode([
                                'topic' => $topic,
                                'purpose' => $purpose,
                            ], JSON_THROW_ON_ERROR),
                        ],
                    ],
                ],
                'finishReason' => 'STOP',
            ],
        ],
        'modelVersion' => 'gemini-test',
        'usageMetadata' => [
            'promptTokenCount' => 10,
            'candidatesTokenCount' => 5,
        ],
    ];
}

function rateLimitTestPlatformPage(): NewsletterPlatformPage
{
    return new class extends NewsletterPlatformPage
    {
        public function fetchDescription(string $senderEmail): ?string
        {
            return null;
        }
    };
}

beforeEach(function () {
    Http::preventStrayRequests();
    config([
        'queue.default' => 'database',
        'queue.connections.database.connection' => 'testing',
        'queue.failed.database' => 'testing',
        'prism.providers.gemini.api_key' => '',
        'tagging.model' => 'gemini-2.5-flash-lite',
        'services.source_classifier' => 'gemini',
    ]);
});

it('keeps running a ClassifySourceJob released more than three times by the rate limiter and classifies it once capacity opens', function () {
    $user = User::factory()->create([
        'preferences' => [
            'auto_tagging' => true,
            'auto_tagging_provider' => 'gemini',
        ],
    ]);

    $aiSettings = app(AiSettings::class);
    $aiSettings->save(AiProvider::Gemini, 'fake-rate-limit-key-1111', null, 'gemini-2.5-flash-lite');
    // Record healthy before dispatching so the successful job does not transition from untested to healthy and queue a backfill
    app(AiConnectionHealth::class)->record($aiSettings->resolve(), null);
    DB::table('jobs')->delete();

    $source = Source::factory()->create([
        'source_name' => 'Queued Design Weekly',
        'primary_domain' => 'queueddesign.example.com',
        'description' => 'Weekly articles on product design.',
        'status_meta' => Source::STATUS_SUCCESS,
        'status_tagging' => Source::STATUS_PENDING,
        'topic' => null,
    ]);

    Http::fake([
        'https://generativelanguage.googleapis.com/*' => Http::response(rateLimitTestGeminiOkResponse('design', 'publication'), 200),
    ]);
    app()->instance(NewsletterPlatformPage::class, rateLimitTestPlatformPage());

    $failedEvents = [];
    Event::listen(JobFailed::class, function (JobFailed $event) use (&$failedEvents): void {
        $failedEvents[] = $event;
    });

    $throttleCalls = 0;
    fakeAiApiThrottle(blockTimes: 4, calls: $throttleCalls);

    ClassifySourceJob::dispatch($source->id, $user->id)->onQueue('low');

    $worker = app('queue.worker');
    $worker->setCache(app('cache')->driver());
    $options = new WorkerOptions(maxTries: 3, sleep: 0);

    // 4 rate-limit releases followed by 1 allowed run: the old $tries = 3 fails on attempt 4 before the limiter allows it.
    for ($attempt = 1; $attempt <= 5; $attempt++) {
        $worker->runNextJob('database', 'low', $options);

        if ($attempt < 5) {
            $this->travel(11)->seconds();
        }
    }

    expect($throttleCalls)->toBe(5)
        ->and($failedEvents)->toHaveCount(0)
        ->and(DB::table('jobs')->count())->toBe(0)
        ->and($source->fresh()->status_tagging)->toBe(Source::STATUS_SUCCESS)
        ->and($source->fresh()->topic)->toBe('design');

    Http::assertSentCount(1);
});

it('still fails a ClassifySourceJob after three real exceptions even after earlier rate-limit releases', function () {
    $user = User::factory()->create([
        'preferences' => [
            'auto_tagging' => true,
            'auto_tagging_provider' => 'gemini',
        ],
    ]);

    app(AiSettings::class)->save(AiProvider::Gemini, 'fake-rate-limit-err-2222', null, 'gemini-2.5-flash-lite');

    $source = Source::factory()->create([
        'source_name' => 'Failing Source',
        'primary_domain' => 'failingsource.example.com',
        'description' => 'Source that hits repeated 500 responses.',
        'status_meta' => Source::STATUS_SUCCESS,
        'status_tagging' => Source::STATUS_PENDING,
        'topic' => null,
    ]);

    Http::fake([
        'https://generativelanguage.googleapis.com/*' => Http::response([
            'error' => ['code' => 500, 'message' => 'Internal server error'],
        ], 500),
    ]);
    app()->instance(NewsletterPlatformPage::class, rateLimitTestPlatformPage());

    $failedEvents = [];
    Event::listen(JobFailed::class, function (JobFailed $event) use (&$failedEvents): void {
        $failedEvents[] = $event;
    });

    $throttleCalls = 0;
    // Released 4 times by the rate limiter, then allowed through and hits 3 real exceptions
    fakeAiApiThrottle(blockTimes: 4, calls: $throttleCalls);

    ClassifySourceJob::dispatch($source->id, $user->id)->onQueue('low');

    $worker = app('queue.worker');
    $worker->setCache(app('cache')->driver());
    $options = new WorkerOptions(maxTries: 3, sleep: 0);

    // 4 rate-limit releases
    for ($i = 0; $i < 4; $i++) {
        $worker->runNextJob('database', 'low', $options);
        $this->travel(11)->seconds();
    }

    expect($failedEvents)->toHaveCount(0)
        ->and(DB::table('jobs')->count())->toBe(1);

    // 1st real exception -> released, not failed yet
    $worker->runNextJob('database', 'low', $options);
    expect($failedEvents)->toHaveCount(0)
        ->and(DB::table('jobs')->count())->toBe(1);
    $this->travel(130)->seconds();

    // 2nd real exception -> released, not failed yet
    $worker->runNextJob('database', 'low', $options);
    expect($failedEvents)->toHaveCount(0)
        ->and(DB::table('jobs')->count())->toBe(1);
    $this->travel(130)->seconds();

    // 3rd real exception -> exceeds $maxExceptions = 3 and fails permanently
    $worker->runNextJob('database', 'low', $options);

    expect($throttleCalls)->toBe(7)
        ->and($failedEvents)->toHaveCount(1)
        ->and(DB::table('jobs')->count())->toBe(0);

    Http::assertSentCount(3);
});

it('fails a ClassifySourceJob immediately without retrying when the provider rejects the key inside a real worker run', function () {
    $user = User::factory()->create([
        'preferences' => [
            'auto_tagging' => true,
            'auto_tagging_provider' => 'gemini',
        ],
    ]);

    $aiSettings = app(AiSettings::class);
    $aiSettings->save(AiProvider::Gemini, 'fake-worker-rejected-key-3333', null, 'gemini-2.5-flash-lite');

    $source = Source::factory()->create([
        'source_name' => 'Rejected Key Source',
        'primary_domain' => 'rejectedkey.example.com',
        'description' => 'Source whose classification hits a 403.',
        'status_meta' => Source::STATUS_SUCCESS,
        'status_tagging' => Source::STATUS_PENDING,
        'topic' => null,
    ]);

    Http::fake([
        'https://generativelanguage.googleapis.com/*' => Http::response([
            'error' => ['code' => 403, 'message' => 'API key rejected', 'status' => 'PERMISSION_DENIED'],
        ], 403),
    ]);
    app()->instance(NewsletterPlatformPage::class, rateLimitTestPlatformPage());

    $failedEvents = [];
    Event::listen(JobFailed::class, function (JobFailed $event) use (&$failedEvents): void {
        $failedEvents[] = $event;
    });

    $throttleCalls = 0;
    fakeAiApiThrottle(blockTimes: 0, calls: $throttleCalls);

    ClassifySourceJob::dispatch($source->id, $user->id)->onQueue('low');

    $worker = app('queue.worker');
    $worker->setCache(app('cache')->driver());
    $options = new WorkerOptions(maxTries: 3, sleep: 0);

    $worker->runNextJob('database', 'low', $options);

    $health = app(AiConnectionHealth::class);

    expect($failedEvents)->toHaveCount(1)
        ->and(DB::table('jobs')->count())->toBe(0)
        ->and($source->fresh()->status_tagging)->toBe(Source::STATUS_FAILED)
        ->and($health->status())->toBe(AiConnectionStatus::Failed)
        ->and($health->problem())->toBe(AiConnectionProblem::KeyRejected)
        ->and($health->blocksJobs())->toBeTrue();

    Http::assertSentCount(1);
});

it('keeps running a ProcessSourceMetaJob released more than three times by the rate limiter', function () {
    $user = User::factory()->create();

    $failedEvents = [];
    Event::listen(JobFailed::class, function (JobFailed $event) use (&$failedEvents): void {
        $failedEvents[] = $event;
    });

    $throttleCalls = 0;
    fakeAiApiThrottle(blockTimes: 4, calls: $throttleCalls);

    // Non-existent source ID exercises the real worker + middleware path without outbound network I/O
    ProcessSourceMetaJob::dispatch($user->id, 999999, null)->onQueue('default');

    $worker = app('queue.worker');
    $worker->setCache(app('cache')->driver());
    $options = new WorkerOptions(maxTries: 3, sleep: 0);

    for ($attempt = 1; $attempt <= 5; $attempt++) {
        $worker->runNextJob('database', 'default', $options);

        if ($attempt < 5) {
            $this->travel(11)->seconds();
        }
    }

    $metaJob = new ProcessSourceMetaJob($user->id, 999999, null);
    $classifyJob = new ClassifySourceJob(1, $user->id);

    expect($throttleCalls)->toBe(5)
        ->and($failedEvents)->toHaveCount(0)
        ->and(DB::table('jobs')->count())->toBe(0)
        ->and($metaJob->tries)->toBe(0)
        ->and($metaJob->maxExceptions)->toBe(3)
        ->and($metaJob->failOnTimeout)->toBeTrue()
        ->and($classifyJob->tries)->toBe(0)
        ->and($classifyJob->maxExceptions)->toBe(3)
        ->and($classifyJob->failOnTimeout)->toBeTrue()
        ->and($classifyJob->uniqueFor)->toBe(21600);
});
