<?php

declare(strict_types=1);

use App\Enums\AiConnectionProblem;
use App\Enums\AiProvider;
use App\Livewire\Settings\SourceSettings;
use App\Models\Source;
use App\Models\User;
use App\Models\UserSourceSetting;
use App\Services\Ai\AiConnectionHealth;
use App\Services\Ai\AiProviderConfig;
use App\Services\Ai\AiSettings;
use App\Services\Tagging\Contracts\SourceClassifier;
use App\Services\Tagging\DTO\ClassificationInput;
use App\Services\Tagging\DTO\ClassificationResult;
use App\Services\Tagging\NewsletterPlatformPage;
use App\Services\Tagging\SourceRedescription;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Redis;
use Livewire\Livewire;

uses(RefreshDatabase::class);

function describeAgainGeminiResponse(string $topic = 'software_development', string $purpose = 'publication'): array
{
    return [
        'candidates' => [
            [
                'content' => [
                    'parts' => [
                        [
                            'text' => json_encode(['topic' => $topic, 'purpose' => $purpose], JSON_THROW_ON_ERROR),
                        ],
                    ],
                ],
                'finishReason' => 'STOP',
            ],
        ],
        'modelVersion' => 'gemini-test',
        'usageMetadata' => ['promptTokenCount' => 10, 'candidatesTokenCount' => 5],
    ];
}

function describeAgainOllamaResponse(string $topic = 'software_development', string $purpose = 'publication', string $model = 'llama3.2:3b'): array
{
    return [
        'model' => $model,
        'message' => [
            'role' => 'assistant',
            'content' => json_encode(['topic' => $topic, 'purpose' => $purpose], JSON_THROW_ON_ERROR),
        ],
        'done' => true,
        'done_reason' => 'stop',
        'prompt_eval_count' => 10,
        'eval_count' => 5,
    ];
}

function fakeDescribeAgainRateLimiter(int $releaseFirstN = 0): void
{
    $limiter = new class($releaseFirstN)
    {
        public function __construct(private int $remainingReleases) {}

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
            if ($this->remainingReleases > 0) {
                $this->remainingReleases--;

                return $failure ? $failure() : null;
            }

            return $callback();
        }
    };

    Redis::shouldReceive('throttle')
        ->with('ai-api')
        ->andReturn($limiter);
}

function setupHealthyGemini(): void
{
    $aiSettings = app(AiSettings::class);
    $aiSettings->save(AiProvider::Gemini, 'fake-describe-gemini-1111', null, 'gemini-2.5-flash-lite');
    app(AiConnectionHealth::class)->record($aiSettings->resolve(), null);
}

function setupHealthyOllama(): void
{
    $aiSettings = app(AiSettings::class);
    $aiSettings->save(AiProvider::Ollama, null, 'http://ollama.local:11434', 'llama3.2:3b');
    app(AiConnectionHealth::class)->record($aiSettings->resolve(), null);
}

function createDescribedSourceFor(User $user, array $overrides = []): Source
{
    $source = Source::factory()->create(array_merge([
        'source_name' => 'Described Source',
        'primary_domain' => 'described.example.com',
        'description' => 'Weekly articles on product design.',
        'status_meta' => Source::STATUS_SUCCESS,
        'status_tagging' => Source::STATUS_SUCCESS,
        'topic' => 'design',
        'purpose' => 'company_updates',
    ], $overrides));

    UserSourceSetting::create([
        'user_id' => $user->id,
        'source_id' => $source->id,
        'status' => 'active',
    ]);

    return $source;
}

function runOneLowQueueJob(): void
{
    Artisan::call('queue:work', [
        'connection' => 'database',
        '--queue' => 'low',
        '--once' => true,
    ]);
}

function drainLowQueue(int $maxSteps = 50): void
{
    for ($i = 0; $i < $maxSteps; $i++) {
        $nextJob = DB::table('jobs')->where('queue', 'low')->orderBy('available_at')->first();
        if ($nextJob === null) {
            return;
        }

        if ($nextJob->available_at > now()->getTimestamp()) {
            $seconds = (int) ($nextJob->available_at - now()->getTimestamp() + 1);
            test()->travel($seconds)->seconds();
        }

        runOneLowQueueJob();
    }
}

beforeEach(function () {
    Http::preventStrayRequests();
    config([
        'prism.providers.gemini.api_key' => '',
        'tagging.model' => 'gemini-2.5-flash-lite',
        'queue.default' => 'database',
    ]);

    $this->app->instance(NewsletterPlatformPage::class, new class extends NewsletterPlatformPage
    {
        public function fetchDescription(string $senderEmail): ?string
        {
            return null;
        }
    });
});

it('switches provider, accepts without the box sending nothing, switches again and accepts with the box sending each once, and resets the box on reopen', function () {
    fakeDescribeAgainRateLimiter();
    setupHealthyGemini();

    $admin = User::factory()->create([
        'email' => 'owner@example.com',
        'preferences' => [
            'auto_tagging' => true,
            'auto_tagging_provider' => 'gemini',
        ],
    ]);
    allowCeUser($admin);
    $this->actingAs($admin);

    $first = createDescribedSourceFor($admin, ['source_name' => 'First Feed', 'topic' => 'design']);
    $second = createDescribedSourceFor($admin, ['source_name' => 'Second Feed', 'topic' => 'science']);

    // 1. Switch provider to Ollama and accept WITHOUT ticking the box
    setupHealthyOllama();

    $component = Livewire::test(SourceSettings::class)
        ->dispatch('ai-settings-updated')
        ->assertSee('Your AI provider is now Ollama')
        ->assertDontSee('2 sources described')
        ->assertDontSee('openDescribeAgainModal', false)
        ->call('openAutoTaggingModal')
        ->assertSet('showAutoTaggingModal', true)
        ->assertSet('describeAgain', false)
        ->assertSee('Also describe my 2 existing sources again')
        ->call('confirmAutoTagging')
        ->assertSet('showAutoTaggingModal', false)
        ->assertSet('describeAgain', false);

    expect($admin->fresh()->acceptsAiProvider(AiProvider::Ollama))->toBeTrue()
        ->and(app(SourceRedescription::class)->progress())->toBeNull();

    drainLowQueue();

    Http::assertNothingSent();
    expect($first->fresh()->topic)->toBe('design')
        ->and($second->fresh()->topic)->toBe('science');

    // 2. Switch provider back to Gemini and accept WITH the box ticked
    setupHealthyGemini();

    Http::fake([
        'https://generativelanguage.googleapis.com/*' => Http::response(describeAgainGeminiResponse('software_development', 'publication'), 200),
    ]);

    $component
        ->dispatch('ai-settings-updated')
        ->call('openAutoTaggingModal')
        ->assertSet('showAutoTaggingModal', true)
        ->assertSet('describeAgain', false)
        ->set('describeAgain', true)
        ->call('confirmAutoTagging')
        ->assertSet('showAutoTaggingModal', false)
        ->assertSet('describeAgain', false);

    expect(app(SourceRedescription::class)->progress())->toBe(['total' => 2, 'left' => 2]);

    drainLowQueue();

    Http::assertSentCount(2);
    expect($first->fresh()->topic)->toBe('software_development')
        ->and($second->fresh()->topic)->toBe('software_development')
        ->and(app(SourceRedescription::class)->progress())->toBeNull();

    // 3. Reopening the consent window shows the box off by default
    setupHealthyOllama();

    $component
        ->dispatch('ai-settings-updated')
        ->call('openAutoTaggingModal')
        ->assertSet('showAutoTaggingModal', true)
        ->assertSet('describeAgain', false)
        ->set('describeAgain', true)
        ->call('cancelAutoTagging')
        ->assertSet('showAutoTaggingModal', false)
        ->assertSet('describeAgain', false)
        ->call('openAutoTaggingModal')
        ->assertSet('describeAgain', false);
});

it('prevents a second run while one is active via UI or start(), and allows starting again after it finishes', function () {
    fakeDescribeAgainRateLimiter();
    setupHealthyOllama();

    $admin = User::factory()->create([
        'email' => 'owner@example.com',
        'preferences' => [
            'auto_tagging' => true,
            'auto_tagging_provider' => 'ollama',
        ],
    ]);
    allowCeUser($admin);
    $this->actingAs($admin);

    createDescribedSourceFor($admin, ['source_name' => 'Alpha']);
    createDescribedSourceFor($admin, ['source_name' => 'Beta']);

    $service = app(SourceRedescription::class);

    $component = Livewire::test(SourceSettings::class)
        ->assertSee('2 sources described')
        ->assertSee('Describe again')
        ->call('openDescribeAgainModal')
        ->assertSet('showDescribeAgainModal', true)
        ->assertSee('Describe sources again')
        ->call('confirmDescribeAgain')
        ->assertSet('showDescribeAgainModal', false)
        ->assertSee('Describing again: 2 of 2 left');

    expect($service->progress())->toBe(['total' => 2, 'left' => 2])
        ->and($service->canStart($admin))->toBeFalse()
        ->and($service->start($admin))->toBeFalse()
        ->and(DB::table('job_batches')->where('name', 'describe-sources-again')->count())->toBe(1);

    // Trying to confirm a second time through the component creates no second batch
    $component
        ->call('openDescribeAgainModal')
        ->call('confirmDescribeAgain');

    expect(DB::table('job_batches')->where('name', 'describe-sources-again')->count())->toBe(1);

    // Finish the first run
    Http::fake([
        'http://ollama.local:11434/*' => Http::response(describeAgainOllamaResponse('finance_investing', 'publication'), 200),
    ]);

    // While the run is active, a poll leaves the aside alone
    $component
        ->call('checkRedescription')
        ->assertNotDispatched('aside-preferences-updated')
        ->assertSee('Describing again: 2 of 2 left');

    drainLowQueue();

    Http::assertSentCount(2);
    expect($service->progress())->toBeNull()
        ->and($service->canStart($admin))->toBeTrue();

    // The poll after the run ends refreshes Top topics and brings the button back, which also stops polling
    $component
        ->call('checkRedescription')
        ->assertDispatched('aside-preferences-updated')
        ->assertDontSee('checkRedescription', false)
        ->assertSee('2 sources described');

    // After finishing, a new run can start
    expect($service->start($admin))->toBeTrue()
        ->and($service->progress())->toBe(['total' => 2, 'left' => 2])
        ->and(DB::table('job_batches')->where('name', 'describe-sources-again')->count())->toBe(2);
});

it('stops sending remaining jobs when the provider switches mid-run, keeps old topics, ends the run, and allows restarting after acceptance', function () {
    fakeDescribeAgainRateLimiter();
    setupHealthyOllama();

    $admin = User::factory()->create([
        'email' => 'owner@example.com',
        'preferences' => [
            'auto_tagging' => true,
            'auto_tagging_provider' => 'ollama',
        ],
    ]);
    allowCeUser($admin);
    $this->actingAs($admin);

    $sources = [
        createDescribedSourceFor($admin, ['source_name' => 'One', 'topic' => 'design']),
        createDescribedSourceFor($admin, ['source_name' => 'Two', 'topic' => 'design']),
        createDescribedSourceFor($admin, ['source_name' => 'Three', 'topic' => 'design']),
    ];

    Http::fake([
        'http://ollama.local:11434/*' => Http::response(describeAgainOllamaResponse('science', 'publication'), 200),
    ]);

    $service = app(SourceRedescription::class);
    expect($service->start($admin))->toBeTrue()
        ->and($service->progress())->toBe(['total' => 3, 'left' => 3]);

    // Loader job runs and queues the 3 ClassifySourceJob instances
    runOneLowQueueJob();
    expect($service->progress())->toBe(['total' => 3, 'left' => 3]);

    // First source runs against Ollama
    runOneLowQueueJob();
    Http::assertSentCount(1);
    expect($service->progress())->toBe(['total' => 3, 'left' => 2]);

    // Provider switches to Gemini mid-run; admin has not accepted Gemini yet
    setupHealthyGemini();

    // Remaining 2 jobs run, send nothing, keep old topics, and finish the batch
    drainLowQueue();

    Http::assertSentCount(1);
    expect($service->progress())->toBeNull();

    $topics = array_map(fn (Source $source): ?string => $source->fresh()->topic, $sources);
    expect(array_count_values($topics))->toBe([
        'science' => 1,
        'design' => 2,
    ]);

    foreach ($sources as $source) {
        expect($source->fresh()->status_tagging)->toBe(Source::STATUS_SUCCESS);
    }

    // Cannot start again until the new provider is accepted
    expect($service->canStart($admin))->toBeFalse();

    Livewire::test(SourceSettings::class)
        ->call('openAutoTaggingModal')
        ->call('confirmAutoTagging');

    $admin->refresh();
    expect($admin->acceptsAiProvider(AiProvider::Gemini))->toBeTrue()
        ->and($service->canStart($admin))->toBeTrue()
        ->and($service->start($admin))->toBeTrue();
});

it('keeps old topic, purpose, and status on a failing source, finishes the counter, and includes it in the next run', function () {
    fakeDescribeAgainRateLimiter();
    setupHealthyOllama();

    $admin = User::factory()->create([
        'email' => 'owner@example.com',
        'preferences' => [
            'auto_tagging' => true,
            'auto_tagging_provider' => 'ollama',
        ],
    ]);
    allowCeUser($admin);
    $this->actingAs($admin);

    $failing = createDescribedSourceFor($admin, [
        'source_name' => 'Flaky Source',
        'topic' => 'design',
        'purpose' => 'company_updates',
    ]);
    $passing = createDescribedSourceFor($admin, [
        'source_name' => 'Steady Source',
        'topic' => 'science',
        'purpose' => 'institution',
    ]);

    $failFlaky = true;
    $seenNames = [];

    $this->app->instance(SourceClassifier::class, new class($failFlaky, $seenNames) implements SourceClassifier
    {
        /** @param  array<int, string>  $seenNames */
        public function __construct(
            private bool &$failFlaky,
            private array &$seenNames,
        ) {}

        public function classify(ClassificationInput $input, AiProviderConfig $config): ClassificationResult
        {
            $this->seenNames[] = $input->name;

            if ($this->failFlaky && $input->name === 'Flaky Source') {
                return ClassificationResult::failed('upstream failure');
            }

            return new ClassificationResult(topic: 'technology', purpose: 'publication');
        }

        public function identifier(AiProviderConfig $config): string
        {
            return 'test-flaky:'.$config->provider->value;
        }
    });

    $service = app(SourceRedescription::class);
    expect($service->start($admin))->toBeTrue();

    drainLowQueue();

    // Failing source keeps its old topic, purpose, and success status
    expect($failing->fresh())
        ->topic->toBe('design')
        ->purpose->toBe('company_updates')
        ->status_tagging->toBe(Source::STATUS_SUCCESS);

    // Passing source is updated
    expect($passing->fresh())
        ->topic->toBe('technology')
        ->purpose->toBeNull()
        ->status_tagging->toBe(Source::STATUS_SUCCESS);

    // Counter reaches the end even though one job failed in the batch
    expect($service->progress())->toBeNull()
        ->and($service->describedCount($admin))->toBe(2);

    // Next run includes the previously failing source
    $failFlaky = false;
    $seenNames = [];

    expect($service->start($admin))->toBeTrue();
    drainLowQueue();

    expect($seenNames)->toContain('Flaky Source')
        ->and($failing->fresh()->topic)->toBe('technology')
        ->and($service->progress())->toBeNull();
});

it('keeps a source released by AiRateLimitMiddleware counted as left in the real batch and finishes it later', function () {
    fakeDescribeAgainRateLimiter(releaseFirstN: 1);
    setupHealthyOllama();

    $admin = User::factory()->create([
        'email' => 'owner@example.com',
        'preferences' => [
            'auto_tagging' => true,
            'auto_tagging_provider' => 'ollama',
        ],
    ]);
    allowCeUser($admin);
    $this->actingAs($admin);

    $first = createDescribedSourceFor($admin, ['source_name' => 'First Throttled', 'topic' => 'design']);
    $second = createDescribedSourceFor($admin, ['source_name' => 'Second Normal', 'topic' => 'design']);

    Http::fake([
        'http://ollama.local:11434/*' => Http::response(describeAgainOllamaResponse('finance_investing', 'publication'), 200),
    ]);

    $service = app(SourceRedescription::class);
    expect($service->start($admin))->toBeTrue();

    // 1. Loader job adds the 2 source jobs to the real batch
    runOneLowQueueJob();
    expect($service->progress())->toBe(['total' => 2, 'left' => 2]);

    // 2. First ClassifySourceJob is released by AiRateLimitMiddleware (10s delay)
    runOneLowQueueJob();
    Http::assertNothingSent();
    expect($service->progress())->toBe(['total' => 2, 'left' => 2]);

    // 3. Second ClassifySourceJob runs and succeeds; released source still counts as 1 left
    runOneLowQueueJob();
    Http::assertSentCount(1);
    expect($service->progress())->toBe(['total' => 2, 'left' => 1]);

    // 4. After the 10-second release delay, the released job runs and finishes the batch
    $this->travel(15)->seconds();
    drainLowQueue();

    Http::assertSentCount(2);
    expect($first->fresh()->topic)->toBe('finance_investing')
        ->and($second->fresh()->topic)->toBe('finance_investing')
        ->and($service->progress())->toBeNull();
});

it('stops blocking once an unfinished run is older than 6 hours', function () {
    setupHealthyOllama();

    $admin = User::factory()->create([
        'email' => 'owner@example.com',
        'preferences' => [
            'auto_tagging' => true,
            'auto_tagging_provider' => 'ollama',
        ],
    ]);
    allowCeUser($admin);
    $this->actingAs($admin);

    createDescribedSourceFor($admin, ['source_name' => 'Stale Run Source']);

    $service = app(SourceRedescription::class);
    expect($service->start($admin))->toBeTrue()
        ->and($service->progress())->toBe(['total' => 1, 'left' => 1])
        ->and($service->canStart($admin))->toBeFalse();

    // Still blocking just before 6 hours
    DB::table('job_batches')
        ->where('name', 'describe-sources-again')
        ->update(['created_at' => now()->subHours(5)->subMinutes(59)->getTimestamp()]);

    expect($service->progress())->not->toBeNull()
        ->and($service->canStart($admin))->toBeFalse()
        ->and($service->start($admin))->toBeFalse();

    // Past 6 hours, it no longer blocks
    DB::table('job_batches')
        ->where('name', 'describe-sources-again')
        ->update(['created_at' => now()->subHours(6)->subMinute()->getTimestamp()]);

    expect($service->progress())->toBeNull()
        ->and($service->canStart($admin))->toBeTrue()
        ->and($service->start($admin))->toBeTrue()
        ->and($service->progress())->toBe(['total' => 1, 'left' => 1]);
});

it('hides both entry points from a non-admin member and blocks or ignores direct calls', function () {
    setupHealthyOllama();

    $admin = User::factory()->create([
        'email' => 'owner@example.com',
        'preferences' => [
            'auto_tagging' => true,
            'auto_tagging_provider' => 'ollama',
        ],
    ]);
    $member = User::factory()->create([
        'email' => 'member@example.com',
        'preferences' => [
            'auto_tagging' => true,
            'auto_tagging_provider' => 'gemini',
        ],
    ]);
    allowCeUser($admin, $member);
    $this->actingAs($member);

    createDescribedSourceFor($member, ['source_name' => 'Member Source 1']);
    createDescribedSourceFor($member, ['source_name' => 'Member Source 2']);

    $service = app(SourceRedescription::class);

    // 1. Consent window hides the tick box for a member and ignores describeAgain = true on submit
    $component = Livewire::test(SourceSettings::class)
        ->call('openAutoTaggingModal')
        ->assertSet('showAutoTaggingModal', true)
        ->assertDontSee('Also describe my')
        ->set('describeAgain', true)
        ->call('confirmAutoTagging')
        ->assertSet('showAutoTaggingModal', false);

    expect($member->fresh()->acceptsAiProvider(AiProvider::Ollama))->toBeTrue()
        ->and($service->progress())->toBeNull()
        ->and(DB::table('job_batches')->where('name', 'describe-sources-again')->count())->toBe(0);

    // 2. Main screen hides the "Describe again" line for a member
    $component
        ->assertDontSee('Describe again')
        ->assertDontSee('2 sources described');

    // 3. Direct call to confirmDescribeAgain returns 403 and queues nothing
    $component
        ->call('confirmDescribeAgain')
        ->assertForbidden();

    expect($service->canStart($member))->toBeFalse()
        ->and($service->start($member))->toBeFalse()
        ->and(DB::table('job_batches')->where('name', 'describe-sources-again')->count())->toBe(0);
});

it('does not start when AI is untested, unhealthy, or not accepted by the admin', function () {
    $aiSettings = app(AiSettings::class);
    $health = app(AiConnectionHealth::class);
    $service = app(SourceRedescription::class);

    // Untested provider (saved without recording a health check)
    $aiSettings->save(AiProvider::Ollama, null, 'http://ollama.local:11434', 'llama3.2:3b');

    $admin = User::factory()->create([
        'email' => 'owner@example.com',
        'preferences' => [
            'auto_tagging' => true,
            'auto_tagging_provider' => 'ollama',
        ],
    ]);
    allowCeUser($admin);
    $this->actingAs($admin);

    createDescribedSourceFor($admin, ['source_name' => 'Guarded Source']);

    expect($service->canStart($admin))->toBeFalse()
        ->and($service->start($admin))->toBeFalse();

    Livewire::test(SourceSettings::class)
        ->assertDontSee('1 source described')
        ->assertDontSee('openDescribeAgainModal', false)
        ->call('confirmDescribeAgain');

    expect(DB::table('job_batches')->where('name', 'describe-sources-again')->count())->toBe(0);

    // Unhealthy with a non-rejection problem (blocksJobs() is false, status is Failed)
    $health->record($aiSettings->resolve(), AiConnectionProblem::Unreachable);

    expect($health->blocksJobs())->toBeFalse()
        ->and($service->canStart($admin))->toBeFalse()
        ->and($service->start($admin))->toBeFalse();

    Livewire::test(SourceSettings::class)
        ->assertDontSee('1 source described')
        ->assertDontSee('openDescribeAgainModal', false)
        ->call('confirmDescribeAgain');

    expect(DB::table('job_batches')->where('name', 'describe-sources-again')->count())->toBe(0);

    // Unhealthy with a rejection problem
    $health->record($aiSettings->resolve(), AiConnectionProblem::ModelNotFound);

    expect($service->canStart($admin))->toBeFalse()
        ->and($service->start($admin))->toBeFalse();

    // Healthy, but admin has not accepted the active provider
    $health->record($aiSettings->resolve(), null);
    $admin->update([
        'preferences' => [
            'auto_tagging' => true,
            'auto_tagging_provider' => 'gemini',
        ],
    ]);
    $admin->refresh();

    expect($service->canStart($admin))->toBeFalse()
        ->and($service->start($admin))->toBeFalse();

    Livewire::test(SourceSettings::class)
        ->assertDontSee('1 source described')
        ->assertDontSee('openDescribeAgainModal', false)
        ->call('confirmDescribeAgain');

    expect(DB::table('job_batches')->where('name', 'describe-sources-again')->count())->toBe(0);
});

it('starts nothing and asks to accept the new provider when the active provider changes while the confirm window is open', function () {
    setupHealthyGemini();

    $admin = User::factory()->create([
        'email' => 'owner@example.com',
        'preferences' => [
            'auto_tagging' => true,
            'auto_tagging_provider' => 'gemini',
        ],
    ]);
    allowCeUser($admin);
    $this->actingAs($admin);

    createDescribedSourceFor($admin, ['source_name' => 'Race Source']);

    $component = Livewire::test(SourceSettings::class)
        ->call('openDescribeAgainModal')
        ->assertSet('showDescribeAgainModal', true)
        ->assertSee('Google Gemini');

    // Provider switches to Ollama while the confirm window is open
    setupHealthyOllama();

    $component
        ->call('confirmDescribeAgain')
        ->assertSet('showDescribeAgainModal', false)
        ->assertSee('Your AI provider is now Ollama')
        ->assertDontSee('openDescribeAgainModal', false);

    expect(DB::table('job_batches')->where('name', 'describe-sources-again')->count())->toBe(0);

    // Accepting it brings the button back, and the run can start
    $component
        ->call('openAutoTaggingModal')
        ->call('confirmAutoTagging')
        ->assertSee('1 source described')
        ->call('openDescribeAgainModal')
        ->call('confirmDescribeAgain');

    expect(app(SourceRedescription::class)->progress())->toBe(['total' => 1, 'left' => 1]);
});

it('never counts more sources left than the total while the run is still being filled', function () {
    setupHealthyOllama();
    $row = ['id' => 'filling', 'name' => SourceRedescription::BATCH_NAME, 'total_jobs' => 201, 'pending_jobs' => 201, 'failed_jobs' => 0, 'failed_job_ids' => '[]', 'created_at' => now()->getTimestamp()];
    DB::table('job_batches')->insert($row);

    expect(app(SourceRedescription::class)->progress())->toBe(['total' => 200, 'left' => 200]);
});

it('shows the charge note for Gemini and omits it for Ollama in both the confirm and consent windows', function () {
    setupHealthyGemini();

    $admin = User::factory()->create([
        'email' => 'owner@example.com',
        'preferences' => [
            'auto_tagging' => true,
            'auto_tagging_provider' => 'ollama',
        ],
    ]);
    allowCeUser($admin);
    $this->actingAs($admin);

    createDescribedSourceFor($admin, ['source_name' => 'Billing Note Source 1']);
    createDescribedSourceFor($admin, ['source_name' => 'Billing Note Source 2']);

    // 1. Gemini consent window (with box ticked) shows charge note
    $component = Livewire::test(SourceSettings::class)
        ->call('openAutoTaggingModal')
        ->set('describeAgain', true)
        ->assertSee('charge', false)
        ->set('describeAgain', false)
        ->call('confirmAutoTagging');

    // 2. Gemini confirm window shows charge note
    $component
        ->call('openDescribeAgainModal')
        ->assertSet('showDescribeAgainModal', true)
        ->assertSee('Google Gemini')
        ->assertSee('charge', false)
        ->call('cancelDescribeAgain')
        ->assertSet('showDescribeAgainModal', false);

    // 3. Switch to Ollama: consent window (with box ticked) omits charge note
    setupHealthyOllama();

    $component
        ->dispatch('ai-settings-updated')
        ->call('openAutoTaggingModal')
        ->set('describeAgain', true)
        ->assertDontSee('charge', false)
        ->set('describeAgain', false)
        ->call('confirmAutoTagging');

    // 4. Ollama confirm window omits charge note
    $component
        ->call('openDescribeAgainModal')
        ->assertSet('showDescribeAgainModal', true)
        ->assertSee('Ollama')
        ->assertDontSee('charge', false);
});
