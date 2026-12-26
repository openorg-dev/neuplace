<?php

declare(strict_types=1);

use App\Enums\AiConnectionProblem;
use App\Enums\AiConnectionStatus;
use App\Enums\AiProvider;
use App\Jobs\BackfillSourceClassificationJob;
use App\Jobs\ClassifySourceJob;
use App\Livewire\Settings\AiSettings as AiSettingsComponent;
use App\Livewire\Settings\SourceSettings;
use App\Models\AiConnectionCheck;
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
use Illuminate\Bus\UniqueLock;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Livewire\Livewire;

uses(RefreshDatabase::class);

function healthTestGeminiOkResponse(string $topic = 'design', string $purpose = 'publication'): array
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

function healthTestOllamaOkResponse(string $topic = 'design', string $purpose = 'publication', string $model = 'llama3.2:3b'): array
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

function healthTestPlatformPage(): NewsletterPlatformPage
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
        'prism.providers.gemini.api_key' => '',
        'tagging.model' => 'gemini-2.5-flash-lite',
        'services.source_classifier' => 'gemini',
    ]);
});

it('does not change stored health when a failed edit tests bad unsaved values', function () {
    Bus::fake([BackfillSourceClassificationJob::class]);

    $owner = User::factory()->create(['email' => 'owner@example.com', 'preferences' => ['auto_tagging' => true]]);
    allowCeUser($owner);
    $this->actingAs($owner);

    $aiSettings = app(AiSettings::class);
    $health = app(AiConnectionHealth::class);

    $aiSettings->save(AiProvider::Gemini, 'fake-stored-good-1111', null, 'gemini-2.5-flash-lite');
    $health->record($aiSettings->resolve(), null);

    // Reset Bus fake after the initial untested -> healthy transition
    Bus::fake([BackfillSourceClassificationJob::class]);

    $storedCheck = AiConnectionCheck::where('provider', 'gemini')->firstOrFail();
    expect($health->status())->toBe(AiConnectionStatus::Healthy);

    // Attempting an edit with a bad unsaved key must not mark the healthy stored key failed or overwrite it
    Http::fake([
        'https://generativelanguage.googleapis.com/*' => function (Request $request) {
            if ($request->header('x-goog-api-key') === ['fake-unsaved-bad-9999']) {
                return Http::response([
                    'error' => ['code' => 403, 'message' => 'Rejected', 'status' => 'PERMISSION_DENIED'],
                ], 403);
            }

            return Http::response(healthTestGeminiOkResponse(), 200);
        },
    ]);

    Livewire::test(AiSettingsComponent::class)
        ->call('updateConnection', 'gemini', 'fake-unsaved-bad-9999', null, 'gemini-2.5-flash-lite')
        ->assertOk()
        ->assertHasErrors(['apiKey'])
        ->assertSee('API key was rejected.');

    $afterBadEdit = AiConnectionCheck::where('provider', 'gemini')->firstOrFail();
    expect($aiSettings->resolve()->apiKey)->toBe('fake-stored-good-1111')
        ->and($health->status())->toBe(AiConnectionStatus::Healthy)
        ->and($afterBadEdit->ok)->toBeTrue()
        ->and($afterBadEdit->problem)->toBeNull()
        ->and($afterBadEdit->fingerprint)->toBe($storedCheck->fingerprint);

    // Direct record() with a mismatched config fingerprint must not change a failed stored key to healthy
    $health->record($aiSettings->resolve(), AiConnectionProblem::KeyRejected);
    expect($health->status())->toBe(AiConnectionStatus::Failed);

    $mismatchedConfig = new AiProviderConfig(
        provider: AiProvider::Gemini,
        apiKey: 'fake-unsaved-good-8888',
        url: null,
        model: 'gemini-2.5-flash-lite',
        origin: 'settings',
        undecryptable: false,
    );
    $health->record($mismatchedConfig, null);

    expect($health->status())->toBe(AiConnectionStatus::Failed)
        ->and($health->problem())->toBe(AiConnectionProblem::KeyRejected);
    Bus::assertNotDispatched(BackfillSourceClassificationJob::class);
});

it('prevents a job started with an old key from marking a newly saved key failed', function () {
    $owner = User::factory()->create(['email' => 'owner@example.com', 'preferences' => ['auto_tagging' => true]]);
    allowCeUser($owner);

    $aiSettings = app(AiSettings::class);
    $health = app(AiConnectionHealth::class);

    $aiSettings->save(AiProvider::Gemini, 'fake-old-key-1111', null, 'gemini-2.5-flash-lite');
    $oldConfig = $aiSettings->resolve();
    $health->record($oldConfig, null);

    // Rotate to a new healthy key while the old config is still in flight
    $aiSettings->save(AiProvider::Gemini, 'fake-new-key-2222', null, 'gemini-2.5-flash-lite');
    $health->record($aiSettings->resolve(), null);
    $newFingerprint = AiConnectionCheck::where('provider', 'gemini')->value('fingerprint');

    // Direct stale record from old config is ignored
    $health->record($oldConfig, AiConnectionProblem::KeyRejected);

    expect($health->status())->toBe(AiConnectionStatus::Healthy)
        ->and($health->problem())->toBeNull()
        ->and(AiConnectionCheck::where('provider', 'gemini')->value('fingerprint'))->toBe($newFingerprint);

    // End-to-end via ClassifySourceJob when key rotates mid-request
    $source = Source::factory()->create([
        'source_name' => 'In-flight Source',
        'primary_domain' => 'inflight.example.com',
        'description' => 'Newsletter being classified during key rotation.',
        'status_meta' => Source::STATUS_SUCCESS,
        'status_tagging' => Source::STATUS_PENDING,
        'topic' => null,
    ]);

    $rotatingClassifier = new class($aiSettings, $health) implements SourceClassifier
    {
        public function __construct(
            private readonly AiSettings $aiSettings,
            private readonly AiConnectionHealth $health,
        ) {}

        public function classify(ClassificationInput $input, AiProviderConfig $config): ClassificationResult
        {
            // Simulate owner saving a brand new working key before this stale request returns 403
            $this->aiSettings->save(AiProvider::Gemini, 'fake-rotated-key-3333', null, 'gemini-2.5-flash-lite');
            $this->health->record($this->aiSettings->resolve(), null);

            return new ClassificationResult(
                topic: null,
                purpose: null,
                error: 'API key was rejected.',
                problem: AiConnectionProblem::KeyRejected,
                providerAnswered: false,
            );
        }

        public function identifier(AiProviderConfig $config): string
        {
            return 'rotating:'.$config->provider->value;
        }
    };

    app()->instance(SourceClassifier::class, $rotatingClassifier);
    app()->instance(NewsletterPlatformPage::class, healthTestPlatformPage());

    app()->call([new ClassifySourceJob($source->id, $owner->id), 'handle']);

    expect($health->status())->toBe(AiConnectionStatus::Healthy)
        ->and($health->problem())->toBeNull()
        ->and($health->blocksJobs())->toBeFalse();
});

it('leaves stored state unchanged on temporary 429 and 503 responses', function (int $status, AiConnectionProblem $expectedProblem) {
    $owner = User::factory()->create(['email' => 'owner@example.com', 'preferences' => ['auto_tagging' => true]]);
    allowCeUser($owner);
    $this->actingAs($owner);

    $aiSettings = app(AiSettings::class);
    $health = app(AiConnectionHealth::class);

    expect($expectedProblem->isTemporary())->toBeTrue()
        ->and($expectedProblem->isRejection())->toBeFalse();

    $aiSettings->save(AiProvider::Gemini, 'fake-temp-key-1111', null, 'gemini-2.5-flash-lite');

    Http::fake([
        'https://generativelanguage.googleapis.com/*' => Http::response([
            'error' => ['code' => $status, 'message' => 'Temporary provider issue'],
        ], $status),
    ]);

    // 1. From Untested: testConnection reports the error in the row but writes no check row
    $untestedComponent = Livewire::test(AiSettingsComponent::class)
        ->call('testConnection', 'gemini')
        ->assertOk()
        ->assertSee($expectedProblem->message(AiProvider::Gemini));

    expect($untestedComponent->get('results.gemini'))->toBe([
        'ok' => false,
        'message' => $expectedProblem->message(AiProvider::Gemini),
    ])
        ->and($health->status())->toBe(AiConnectionStatus::Untested)
        ->and(AiConnectionCheck::count())->toBe(0);

    // 2. From Healthy: temporary failure in testConnection or record() leaves it Healthy
    $health->record($aiSettings->resolve(), null);
    expect($health->status())->toBe(AiConnectionStatus::Healthy);

    $healthyComponent = Livewire::test(AiSettingsComponent::class)
        ->call('testConnection', 'gemini')
        ->assertOk()
        ->assertSee($expectedProblem->message(AiProvider::Gemini));

    expect($healthyComponent->get('results.gemini'))->toBe([
        'ok' => false,
        'message' => $expectedProblem->message(AiProvider::Gemini),
    ]);

    expect($health->status())->toBe(AiConnectionStatus::Healthy)
        ->and($health->problem())->toBeNull()
        ->and($health->blocksJobs())->toBeFalse();

    $health->record($aiSettings->resolve(), $expectedProblem);

    expect($health->status())->toBe(AiConnectionStatus::Healthy)
        ->and($health->problem())->toBeNull();
})->with([
    '429 rate limited' => [429, AiConnectionProblem::RateLimited],
    '503 overloaded' => [503, AiConnectionProblem::Overloaded],
]);

it('marks unreachable as failed without blocking jobs, and recovers to healthy on a successful job', function () {
    Bus::fake([BackfillSourceClassificationJob::class, ClassifySourceJob::class]);

    $owner = User::factory()->create([
        'email' => 'owner@example.com',
        'preferences' => [
            'auto_tagging' => true,
            'auto_tagging_provider' => 'ollama',
        ],
    ]);
    allowCeUser($owner);
    $this->actingAs($owner);

    $aiSettings = app(AiSettings::class);
    $health = app(AiConnectionHealth::class);

    $reachable = false;
    Http::fake([
        'http://ollama.local:11434/*' => function () use (&$reachable) {
            if (! $reachable) {
                throw new ConnectionException('cURL error 7: Failed to connect to ollama.local port 11434');
            }

            return Http::response(healthTestOllamaOkResponse('science', 'institution'), 200);
        },
    ]);

    // 1. Configured Ollama becomes unreachable: testConnection marks Failed (Unreachable), but jobs are NOT blocked
    $aiSettings->save(AiProvider::Ollama, null, 'http://ollama.local:11434', 'llama3.2:3b');

    Livewire::test(AiSettingsComponent::class)
        ->call('testConnection', 'ollama')
        ->assertHasNoErrors()
        ->assertSee('Could not reach Ollama.');

    expect($aiSettings->activeProvider())->toBe(AiProvider::Ollama)
        ->and($health->status())->toBe(AiConnectionStatus::Failed)
        ->and($health->problem())->toBe(AiConnectionProblem::Unreachable)
        ->and($health->blocksJobs())->toBeFalse();

    Livewire::test(SourceSettings::class)
        ->assertSee('AI is not working: Could not reach Ollama. Check');

    // 2. Ollama comes back online: a queued job still runs, succeeds, and flips health to Healthy (triggering backfill)
    $reachable = true;
    $source = Source::factory()->create([
        'source_name' => 'Science Daily',
        'primary_domain' => 'sciencedaily.example.com',
        'description' => 'Research updates in physics and biology.',
        'status_meta' => Source::STATUS_SUCCESS,
        'status_tagging' => Source::STATUS_PENDING,
        'topic' => null,
    ]);
    UserSourceSetting::create(['user_id' => $owner->id, 'source_id' => $source->id, 'status' => 'active']);
    app()->instance(NewsletterPlatformPage::class, healthTestPlatformPage());

    app()->call([new ClassifySourceJob($source->id, $owner->id), 'handle']);

    expect($source->fresh()->status_tagging)->toBe(Source::STATUS_SUCCESS)
        ->and($source->fresh()->topic)->toBe('science')
        ->and($health->status())->toBe(AiConnectionStatus::Healthy)
        ->and($health->problem())->toBeNull();

    Bus::assertDispatched(
        BackfillSourceClassificationJob::class,
        fn (BackfillSourceClassificationJob $job): bool => $job->userId === $owner->id && $job->queue === 'low',
    );
});

it('shows only a neutral notice with no reason and no link to non-owners across all non-healthy states', function () {
    $owner = User::factory()->create(['email' => 'owner@example.com', 'preferences' => []]);
    $member = User::factory()->create(['email' => 'member@example.com', 'preferences' => []]);
    allowCeUser($owner, $member);

    $aiSettings = app(AiSettings::class);
    $health = app(AiConnectionHealth::class);

    $this->actingAs($member);

    // 1. Not configured
    $notConfiguredHtml = Livewire::test(SourceSettings::class)
        ->assertSee('AI is not available right now.')
        ->assertDontSee('Set up AI in')
        ->assertDontSee('API key was rejected.')
        ->html();

    expect($notConfiguredHtml)->not->toContain('settings-select')
        ->and($notConfiguredHtml)->not->toContain(route('settings.index', ['page' => 'ai']));

    // 2. Untested
    $aiSettings->save(AiProvider::Gemini, 'fake-member-key-1111', null, 'gemini-2.5-flash-lite');
    expect($health->status())->toBe(AiConnectionStatus::Untested);

    $untestedHtml = Livewire::test(SourceSettings::class)
        ->assertSee('AI is not available right now.')
        ->assertDontSee('Test your AI connection')
        ->html();

    expect($untestedHtml)->not->toContain('settings-select')
        ->and($untestedHtml)->not->toContain(route('settings.index', ['page' => 'ai']));

    // 3. Failed (KeyRejected)
    $health->record($aiSettings->resolve(), AiConnectionProblem::KeyRejected);
    expect($health->status())->toBe(AiConnectionStatus::Failed);

    $failedHtml = Livewire::test(SourceSettings::class)
        ->assertSee('AI is not available right now.')
        ->assertDontSee('API key was rejected.')
        ->assertDontSee('AI is not working')
        ->assertDontSee('Check Settings')
        ->html();

    expect($failedHtml)->not->toContain('settings-select')
        ->and($failedHtml)->not->toContain(route('settings.index', ['page' => 'ai']));

    // 4. Healthy: no notice line at all
    $health->record($aiSettings->resolve(), null);
    expect($health->status())->toBe(AiConnectionStatus::Healthy);

    Livewire::test(SourceSettings::class)
        ->assertDontSee('AI is not available right now.')
        ->assertDontSee('AI is not working');
});

it('never leaks the API key or health fingerprint in HTML, Livewire snapshots, or logs', function () {
    $owner = User::factory()->create(['email' => 'owner@example.com', 'preferences' => []]);
    allowCeUser($owner);
    $this->actingAs($owner);

    $secretKey = 'fake-secret-health-key-7429';
    $logged = [];
    Log::listen(function ($event) use (&$logged): void {
        $logged[] = $event->message.' '.json_encode($event->context);
    });

    Http::fake([
        'https://generativelanguage.googleapis.com/*' => Http::response([
            'error' => ['code' => 403, 'message' => 'Rejected '.$secretKey, 'status' => 'PERMISSION_DENIED'],
        ], 403),
    ]);

    $aiFailedConnect = Livewire::test(AiSettingsComponent::class)
        ->call('connect', 'gemini', $secretKey, null, null)
        ->assertHasErrors(['apiKey']);

    expect($aiFailedConnect->html())->not->toContain($secretKey)
        ->and(json_encode($aiFailedConnect->snapshot))->not->toContain($secretKey);

    app(AiSettings::class)->save(AiProvider::Gemini, $secretKey, null, 'gemini-2.5-flash-lite');
    $ai = Livewire::test(AiSettingsComponent::class)
        ->call('testConnection', 'gemini')
        ->assertOk();

    $check = AiConnectionCheck::where('provider', 'gemini')->firstOrFail();
    $fingerprint = $check->fingerprint;

    expect($fingerprint)->toBeString()
        ->and(strlen($fingerprint))->toBe(64)
        ->and($fingerprint)->not->toContain($secretKey);

    $content = Livewire::test(SourceSettings::class)->assertOk();

    foreach ([$ai->html(), json_encode($ai->snapshot), $content->html(), json_encode($content->snapshot)] as $surface) {
        expect($surface)->not->toContain($secretKey)
            ->and($surface)->not->toContain($fingerprint);
    }

    foreach ($logged as $entry) {
        expect($entry)->not->toContain($secretKey)
            ->and($entry)->not->toContain($fingerprint);
    }
});

it('sends no HTTP requests when opening Content in any connection health state', function () {
    $owner = User::factory()->create(['email' => 'owner@example.com', 'preferences' => []]);
    allowCeUser($owner);
    $this->actingAs($owner);

    $aiSettings = app(AiSettings::class);
    $health = app(AiConnectionHealth::class);

    // NotConfigured
    Livewire::test(SourceSettings::class)->assertOk();

    // Untested
    $aiSettings->save(AiProvider::Gemini, 'fake-no-http-1111', null, 'gemini-2.5-flash-lite');
    Livewire::test(SourceSettings::class)->assertOk();

    // Failed
    $health->record($aiSettings->resolve(), AiConnectionProblem::KeyRejected);
    Livewire::test(SourceSettings::class)->assertOk();

    // Healthy
    $health->record($aiSettings->resolve(), null);
    Livewire::test(SourceSettings::class)->assertOk();
    $this->get(route('settings.viewer'))->assertOk();

    Http::assertNothingSent();
});

it('stores nothing and sends no HTTP request when the connection test rate limit is reached', function () {
    $owner = User::factory()->create(['email' => 'owner@example.com', 'preferences' => []]);
    allowCeUser($owner);
    $this->actingAs($owner);

    Http::fake([
        'https://generativelanguage.googleapis.com/*' => Http::response(healthTestGeminiOkResponse(), 200),
        'http://ollama.local:11434/*' => Http::response(healthTestOllamaOkResponse(), 200),
    ]);

    app(AiSettings::class)->save(AiProvider::Gemini, 'fake-limit-key-0001', null, 'gemini-2.5-flash-lite');

    $ai = Livewire::test(AiSettingsComponent::class);

    // Exhaust the 5-per-minute ai_connection_test rate limit
    for ($i = 1; $i <= 5; $i++) {
        $ai
            ->call('testConnection', 'gemini')
            ->assertOk()
            ->assertSee('Connection succeeded.');
    }

    Http::assertSentCount(5);

    // Connecting Ollama at the rate limit stores nothing and sends no HTTP request
    $ai
        ->call('connect', 'ollama', null, 'http://ollama.local:11434', 'llama3.2:3b')
        ->assertHasErrors(['connection']);

    // Editing Gemini at the rate limit leaves the saved key unchanged and sends no HTTP request
    $ai
        ->call('updateConnection', 'gemini', 'fake-updated-at-limit-9999', null, 'gemini-2.5-flash')
        ->assertHasErrors(['connection']);

    Http::assertSentCount(5);

    expect(app(AiSettings::class)->resolve(AiProvider::Ollama)->isConfigured())->toBeFalse()
        ->and(app(AiSettings::class)->resolve(AiProvider::Gemini)->apiKey)->toBe('fake-limit-key-0001')
        ->and(app(AiSettings::class)->resolve(AiProvider::Gemini)->model)->toBe('gemini-2.5-flash-lite');
});

it('does not queue backfill when testing a saved but inactive provider', function () {
    Bus::fake([BackfillSourceClassificationJob::class]);

    $owner = User::factory()->create([
        'email' => 'owner@example.com',
        'preferences' => [
            'auto_tagging' => true,
            'auto_tagging_provider' => 'gemini',
        ],
    ]);
    allowCeUser($owner);
    $this->actingAs($owner);

    $aiSettings = app(AiSettings::class);
    $health = app(AiConnectionHealth::class);

    // Save Ollama first, then save Gemini so Gemini is active and Ollama is saved-but-inactive
    $aiSettings->save(AiProvider::Ollama, null, 'http://ollama.local:11434', 'llama3.2:3b');
    $aiSettings->save(AiProvider::Gemini, 'fake-active-gemini-1111', null, 'gemini-2.5-flash-lite');
    $health->record($aiSettings->resolve(AiProvider::Gemini), null);

    // Reset Bus fake after initial healthy transition
    Bus::fake([BackfillSourceClassificationJob::class]);

    Http::fake([
        'http://ollama.local:11434/*' => Http::response(healthTestOllamaOkResponse(), 200),
    ]);

    // Owner tests the inactive Ollama row
    Livewire::test(AiSettingsComponent::class)
        ->call('testConnection', 'ollama')
        ->assertHasNoErrors()
        ->assertSee('Connection succeeded.');

    expect($aiSettings->activeProvider())->toBe(AiProvider::Gemini)
        ->and(AiConnectionCheck::where('provider', 'ollama')->value('ok'))->toBeTruthy();

    Bus::assertNotDispatched(BackfillSourceClassificationJob::class);
});

it('leaves connection health untouched when a source has empty classification input', function () {
    config(['prism.providers.gemini.api_key' => 'fake-env-empty-input-1234']);
    Bus::fake([BackfillSourceClassificationJob::class]);

    $owner = User::factory()->create([
        'email' => 'owner@example.com',
        'preferences' => [
            'auto_tagging' => true,
            'auto_tagging_provider' => 'gemini',
        ],
    ]);
    allowCeUser($owner);

    $health = app(AiConnectionHealth::class);
    expect($health->status())->toBe(AiConnectionStatus::Untested);

    $emptySource = Source::factory()->create([
        'source_name' => '',
        'primary_domain' => null,
        'description' => null,
        'status_meta' => Source::STATUS_SUCCESS,
        'status_tagging' => Source::STATUS_PENDING,
        'topic' => null,
    ]);

    app()->instance(NewsletterPlatformPage::class, healthTestPlatformPage());
    app()->call([new ClassifySourceJob($emptySource->id, $owner->id), 'handle']);

    Http::assertNothingSent();
    expect($health->status())->toBe(AiConnectionStatus::Untested)
        ->and(AiConnectionCheck::count())->toBe(0);
});

it('reports healthy when using the local random classifier and hides provider-change consent until healthy', function () {
    config(['services.source_classifier' => 'random']);
    expect(app(AiConnectionHealth::class)->status())->toBe(AiConnectionStatus::Healthy);

    // Switch back to gemini: provider-change consent line must only show when Healthy
    config(['services.source_classifier' => 'gemini']);

    $owner = User::factory()->create([
        'email' => 'owner@example.com',
        'preferences' => [
            'auto_tagging' => true,
            'auto_tagging_provider' => 'gemini',
        ],
    ]);
    allowCeUser($owner);
    $this->actingAs($owner);

    $aiSettings = app(AiSettings::class);
    $health = app(AiConnectionHealth::class);

    $aiSettings->save(AiProvider::Ollama, null, 'http://ollama.local:11434', 'llama3.2:3b');

    // Untested: no provider-change consent line
    expect($health->status())->toBe(AiConnectionStatus::Untested);
    Livewire::test(SourceSettings::class)
        ->assertDontSee('Your AI provider is now Ollama');

    // Failed: no provider-change consent line
    $health->record($aiSettings->resolve(), AiConnectionProblem::Unreachable);
    Livewire::test(SourceSettings::class)
        ->assertDontSee('Your AI provider is now Ollama');

    // Healthy: provider-change consent line appears
    $health->record($aiSettings->resolve(), null);
    Livewire::test(SourceSettings::class)
        ->assertSee('Your AI provider is now Ollama');
});

it('leaves stored health unchanged and queues no backfill when a job gets an unusable answer, a timeout, or HTTP 500', function (string $scenario) {
    Bus::fake([BackfillSourceClassificationJob::class]);

    $owner = User::factory()->create([
        'email' => 'owner@example.com',
        'preferences' => [
            'auto_tagging' => true,
            'auto_tagging_provider' => 'gemini',
        ],
    ]);
    allowCeUser($owner);

    $aiSettings = app(AiSettings::class);
    $health = app(AiConnectionHealth::class);
    $aiSettings->save(AiProvider::Gemini, 'fake-non-wide-key-1111', null, 'gemini-2.5-flash-lite');

    Http::fake([
        'https://generativelanguage.googleapis.com/*' => function () use ($scenario) {
            return match ($scenario) {
                'unusable' => Http::response([
                    'candidates' => [
                        [
                            'content' => [
                                'parts' => [
                                    ['text' => json_encode(['unrelated' => 'value'], JSON_THROW_ON_ERROR)],
                                ],
                            ],
                            'finishReason' => 'STOP',
                        ],
                    ],
                    'modelVersion' => 'gemini-test',
                    'usageMetadata' => ['promptTokenCount' => 10, 'candidatesTokenCount' => 5],
                ], 200),
                'timeout' => throw new ConnectionException('cURL error 28: Operation timed out after 30001 milliseconds with 0 bytes received'),
                'server_error' => Http::response([
                    'error' => ['code' => 500, 'message' => 'Internal server error'],
                ], 500),
            };
        },
    ]);

    app()->instance(NewsletterPlatformPage::class, healthTestPlatformPage());

    // 1. From Untested: job throws, state stays Untested, no check row written, no backfill queued
    $firstSource = Source::factory()->create([
        'source_name' => 'Untested Failure Source',
        'primary_domain' => 'untestedfailure.example.com',
        'description' => 'Newsletter description.',
        'status_meta' => Source::STATUS_SUCCESS,
        'status_tagging' => Source::STATUS_PENDING,
        'topic' => null,
    ]);

    expect($health->status())->toBe(AiConnectionStatus::Untested);
    expect(fn () => app()->call([new ClassifySourceJob($firstSource->id, $owner->id), 'handle']))
        ->toThrow(RuntimeException::class);

    expect($health->status())->toBe(AiConnectionStatus::Untested)
        ->and($health->problem())->toBeNull()
        ->and(AiConnectionCheck::count())->toBe(0);
    Bus::assertNotDispatched(BackfillSourceClassificationJob::class);

    // 2. From Healthy: job throws, state stays Healthy, no backfill queued
    $health->record($aiSettings->resolve(), null);
    Bus::fake([BackfillSourceClassificationJob::class]);
    expect($health->status())->toBe(AiConnectionStatus::Healthy);

    $secondSource = Source::factory()->create([
        'source_name' => 'Healthy Failure Source',
        'primary_domain' => 'healthyfailure.example.com',
        'description' => 'Another newsletter description.',
        'status_meta' => Source::STATUS_SUCCESS,
        'status_tagging' => Source::STATUS_PENDING,
        'topic' => null,
    ]);

    expect(fn () => app()->call([new ClassifySourceJob($secondSource->id, $owner->id), 'handle']))
        ->toThrow(RuntimeException::class);

    expect($health->status())->toBe(AiConnectionStatus::Healthy)
        ->and($health->problem())->toBeNull()
        ->and($health->blocksJobs())->toBeFalse();
    Bus::assertNotDispatched(BackfillSourceClassificationJob::class);
})->with([
    'unusable answer' => ['unusable'],
    'timeout' => ['timeout'],
    'HTTP 500' => ['server_error'],
]);

it('queues the waiting sources when the owner switches back to a provider that was already healthy', function () {
    Bus::fake([BackfillSourceClassificationJob::class]);

    $owner = User::factory()->create([
        'email' => 'owner@example.com',
        'preferences' => [
            'auto_tagging' => true,
            'auto_tagging_provider' => 'gemini',
        ],
    ]);
    allowCeUser($owner);
    $this->actingAs($owner);

    Http::fake([
        'https://generativelanguage.googleapis.com/*' => Http::response(healthTestGeminiOkResponse(), 200),
        'http://ollama.local:11434/*' => Http::response(healthTestOllamaOkResponse(), 200),
    ]);

    $aiSettings = app(AiSettings::class);
    $aiSettings->save(AiProvider::Gemini, 'fake-switch-back-1111', null, null);
    app(AiConnectionHealth::class)->record($aiSettings->resolve(), null);

    // Forget the setup backfill, including its uniqueness lock
    $resetBackfill = function () use ($owner): void {
        (new UniqueLock(app('cache')->driver()))->release(new BackfillSourceClassificationJob($owner->id));
        Bus::fake([BackfillSourceClassificationJob::class]);
    };
    $resetBackfill();

    // Connecting Ollama while Gemini is in use keeps Gemini active and queues nothing
    $ai = Livewire::test(AiSettingsComponent::class)
        ->call('connect', 'ollama', null, 'http://ollama.local:11434', 'llama3.2:3b')
        ->assertHasNoErrors();
    Bus::assertNotDispatched(BackfillSourceClassificationJob::class);

    // Confirming the switch to Ollama counts as the owner's consent to it, so their waiting sources are queued
    $ai->call('useProvider', 'ollama')->assertHasNoErrors();
    Bus::assertDispatchedTimes(BackfillSourceClassificationJob::class, 1);
    expect($owner->fresh()->preferences['auto_tagging_provider'])->toBe('ollama');

    // Switching back to Gemini with the same key queues the sources that arrived in between
    $resetBackfill();
    $ai->call('useProvider', 'gemini')->assertHasNoErrors();
    Bus::assertDispatchedTimes(BackfillSourceClassificationJob::class, 1);
    expect($owner->fresh()->preferences['auto_tagging_provider'])->toBe('gemini');

    // Disconnecting Gemini and reconnecting Gemini with the same values queues waiting sources
    $resetBackfill();
    $ai->call('disconnect', 'gemini')->assertHasNoErrors();
    $ai->call('connect', 'gemini', 'fake-switch-back-1111', null, null)->assertHasNoErrors();
    Bus::assertDispatchedTimes(BackfillSourceClassificationJob::class, 1);
});
