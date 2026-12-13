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
use App\Services\Ai\AiSettings;
use App\Services\Tagging\NewsletterPlatformPage;
use Illuminate\Bus\UniqueLock;
use Illuminate\Contracts\Cache\Repository as CacheRepository;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

uses(RefreshDatabase::class);

function healthJourneyGeminiOkResponse(string $topic = 'software_development', string $purpose = 'publication'): array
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

function healthJourneyPlatformPage(): NewsletterPlatformPage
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

it('walks the owner through not configured, rejected key, healthy key, consent, job rejection, recovery with backfill, and turning off while failed', function () {
    Bus::fake([BackfillSourceClassificationJob::class, ClassifySourceJob::class]);

    $owner = User::factory()->create(['email' => 'owner@example.com', 'preferences' => []]);
    allowCeUser($owner);
    $this->actingAs($owner);

    $health = app(AiConnectionHealth::class);
    $aiSettings = app(AiSettings::class);

    $responseMode = 'reject';
    Http::fake([
        'https://generativelanguage.googleapis.com/*' => function () use (&$responseMode) {
            if ($responseMode === 'ok') {
                return Http::response(healthJourneyGeminiOkResponse(), 200);
            }

            return Http::response([
                'error' => [
                    'code' => 403,
                    'message' => 'API key rejected',
                    'status' => 'PERMISSION_DENIED',
                ],
            ], 403);
        },
    ]);

    // 1. Not configured: Content shows setup notice, switch cannot open, nothing queued or sent
    expect($health->status())->toBe(AiConnectionStatus::NotConfigured)
        ->and($health->problem())->toBeNull()
        ->and($health->blocksJobs())->toBeFalse();

    $content = Livewire::test(SourceSettings::class)
        ->assertSet('auto_tagging', false)
        ->assertSee('Set up AI in')
        ->set('auto_tagging', true)
        ->assertSet('showAutoTaggingModal', false)
        ->assertSet('auto_tagging', false)
        ->call('openAutoTaggingModal')
        ->assertSet('showAutoTaggingModal', false)
        ->assertSet('auto_tagging', false);

    expect($content->html())->toContain(route('settings.index', ['page' => 'ai']));
    Bus::assertNotDispatched(BackfillSourceClassificationJob::class);
    Http::assertNothingSent();

    // 2. Save a rejected key: save succeeds, state becomes failed with reason, switch still cannot open, nothing queued
    $ai = Livewire::test(AiSettingsComponent::class)
        ->set('apiKey', 'fake-rejected-key-1111')
        ->call('save')
        ->assertHasNoErrors()
        ->assertDispatched('ai-settings-updated')
        ->assertSee('AI settings saved, but: API key was rejected.')
        ->assertSet('apiKey', '');

    expect($aiSettings->resolve()->apiKey)->toBe('fake-rejected-key-1111')
        ->and($health->status())->toBe(AiConnectionStatus::Failed)
        ->and($health->problem())->toBe(AiConnectionProblem::KeyRejected)
        ->and($health->blocksJobs())->toBeTrue();

    $content
        ->dispatch('ai-settings-updated')
        ->assertSet('auto_tagging', false)
        ->assertSee('AI is not working: API key was rejected. Check')
        ->assertDontSee('Set up AI in')
        ->set('auto_tagging', true)
        ->assertSet('showAutoTaggingModal', false)
        ->assertSet('auto_tagging', false)
        ->call('openAutoTaggingModal')
        ->assertSet('showAutoTaggingModal', false)
        ->call('confirmAutoTagging')
        ->assertSet('showAutoTaggingModal', false)
        ->assertSet('auto_tagging', false);

    expect($owner->fresh()->preferences['auto_tagging'] ?? null)->toBeNull();
    Bus::assertNotDispatched(BackfillSourceClassificationJob::class);
    Http::assertSentCount(1);

    // 3. Save a good key: state becomes healthy, notice line disappears
    $responseMode = 'ok';

    $ai
        ->set('apiKey', 'fake-good-key-2222')
        ->call('save')
        ->assertHasNoErrors()
        ->assertDispatched('ai-settings-updated')
        ->assertSee('AI settings saved. Connection succeeded.')
        ->assertSet('apiKey', '');

    expect($health->status())->toBe(AiConnectionStatus::Healthy)
        ->and($health->problem())->toBeNull()
        ->and($health->blocksJobs())->toBeFalse();

    $content
        ->dispatch('ai-settings-updated')
        ->assertSet('auto_tagging', false)
        ->assertDontSee('AI is not working')
        ->assertDontSee('Set up AI in')
        ->assertDontSee('Test your AI connection');

    Bus::assertNotDispatched(BackfillSourceClassificationJob::class);
    Http::assertSentCount(2);

    // 4. Turn on and accept consent: preference and consent stored, backfill queued
    $content
        ->call('openAutoTaggingModal')
        ->assertSet('showAutoTaggingModal', true)
        ->call('confirmAutoTagging')
        ->assertSet('showAutoTaggingModal', false)
        ->assertSet('auto_tagging', true);

    $owner->refresh();
    expect($owner->preferences['auto_tagging'])->toBeTrue()
        ->and($owner->preferences['auto_tagging_provider'])->toBe('gemini')
        ->and($owner->preferences['auto_tagging_consented_at'])->not->toBeNull();

    Bus::assertDispatchedTimes(BackfillSourceClassificationJob::class, 1);

    // 5. Key rejected in a background job: state becomes failed, notice returns, preference and consent stay, subsequent jobs stop
    $firstSource = Source::factory()->create([
        'source_name' => 'Engineering Notes',
        'primary_domain' => 'engnotes.example.com',
        'description' => 'Notes on systems engineering.',
        'status_meta' => Source::STATUS_SUCCESS,
        'status_tagging' => Source::STATUS_PENDING,
        'topic' => null,
    ]);
    $secondSource = Source::factory()->create([
        'source_name' => 'Architecture Weekly',
        'primary_domain' => 'archweekly.example.com',
        'description' => 'Weekly architecture newsletter.',
        'status_meta' => Source::STATUS_SUCCESS,
        'status_tagging' => Source::STATUS_PENDING,
        'topic' => null,
    ]);
    UserSourceSetting::create(['user_id' => $owner->id, 'source_id' => $firstSource->id, 'status' => 'active']);
    UserSourceSetting::create(['user_id' => $owner->id, 'source_id' => $secondSource->id, 'status' => 'active']);

    // Creating UserSourceSetting rows for an opted-in user while healthy triggers the observer; reset Bus and release the faked Step 4 backfill's unique lock before testing blocked behaviour and later recovery backfill
    Bus::fake([BackfillSourceClassificationJob::class, ClassifySourceJob::class]);
    (new UniqueLock(app(CacheRepository::class)))->release(new BackfillSourceClassificationJob($owner->id));

    $responseMode = 'reject';
    app()->instance(NewsletterPlatformPage::class, healthJourneyPlatformPage());

    $firstJob = new ClassifySourceJob($firstSource->id, $owner->id);
    app()->call([$firstJob, 'handle']);

    expect($firstSource->fresh()->status_tagging)->toBe(Source::STATUS_FAILED)
        ->and($health->status())->toBe(AiConnectionStatus::Failed)
        ->and($health->problem())->toBe(AiConnectionProblem::KeyRejected)
        ->and($health->blocksJobs())->toBeTrue();

    Http::assertSentCount(3);

    $content
        ->dispatch('ai-settings-updated')
        ->assertSet('auto_tagging', true)
        ->assertSee('AI is not working: API key was rejected. Check');

    $owner->refresh();
    expect($owner->preferences['auto_tagging'])->toBeTrue()
        ->and($owner->preferences['auto_tagging_provider'])->toBe('gemini');

    // Subsequent jobs, backfill, and reclassify stop quietly while blocked
    $secondJob = new ClassifySourceJob($secondSource->id, $owner->id);
    app()->call([$secondJob, 'handle']);
    app()->call([new BackfillSourceClassificationJob($owner->id), 'handle']);
    $this->artisan('tagging:reclassify', ['--user' => $owner->id]);

    Http::assertSentCount(3);
    expect($secondSource->fresh()->status_tagging)->toBe(Source::STATUS_PENDING);
    Bus::assertNotDispatched(ClassifySourceJob::class);

    // 6. Save a good key again: notice gone, still on without re-enabling, backfill queued for opted-in owner
    $responseMode = 'ok';

    $ai
        ->set('apiKey', 'fake-good-key-3333')
        ->call('save')
        ->assertHasNoErrors()
        ->assertDispatched('ai-settings-updated')
        ->assertSee('AI settings saved. Connection succeeded.');

    expect($health->status())->toBe(AiConnectionStatus::Healthy)
        ->and($health->problem())->toBeNull()
        ->and($health->blocksJobs())->toBeFalse();

    Bus::assertDispatchedTimes(BackfillSourceClassificationJob::class, 1);
    Bus::assertDispatched(
        BackfillSourceClassificationJob::class,
        fn (BackfillSourceClassificationJob $job): bool => $job->userId === $owner->id && $job->queue === 'low',
    );

    $content
        ->dispatch('ai-settings-updated')
        ->assertSet('auto_tagging', true)
        ->assertDontSee('AI is not working');

    // 7. Break connection again, turn off while failed, then confirm it cannot be turned back on while failed
    $responseMode = 'reject';

    $ai
        ->set('apiKey', 'fake-rejected-key-4444')
        ->call('save')
        ->assertHasNoErrors()
        ->assertDispatched('ai-settings-updated')
        ->assertSee('AI settings saved, but: API key was rejected.');

    expect($health->status())->toBe(AiConnectionStatus::Failed);

    $content
        ->dispatch('ai-settings-updated')
        ->assertSet('auto_tagging', true)
        ->assertSee('AI is not working: API key was rejected. Check')
        ->set('auto_tagging', false)
        ->assertSet('auto_tagging', false)
        ->assertSet('showAutoTaggingModal', false);

    expect($owner->fresh()->preferences['auto_tagging'])->toBeFalse();

    // Undoing the turn-off while still failed must be blocked
    $content
        ->set('auto_tagging', true)
        ->assertSet('showAutoTaggingModal', false)
        ->assertSet('auto_tagging', false);

    expect($owner->fresh()->preferences['auto_tagging'])->toBeFalse();
});

it('walks the owner through an env-only key from untested to healthy, then invalidates and retests on model change', function () {
    config([
        'prism.providers.gemini.api_key' => 'fake-env-key-1234',
        'tagging.model' => 'gemini-2.5-flash-lite',
    ]);
    Bus::fake([BackfillSourceClassificationJob::class]);

    $owner = User::factory()->create(['email' => 'owner@example.com', 'preferences' => []]);
    allowCeUser($owner);
    $this->actingAs($owner);

    $health = app(AiConnectionHealth::class);
    $aiSettings = app(AiSettings::class);

    $requestedModels = [];
    $failCustomModel = true;

    Http::fake([
        'https://generativelanguage.googleapis.com/*' => function (Request $request) use (&$requestedModels, &$failCustomModel) {
            if (preg_match('#models/([^:]+):generateContent#', $request->url(), $matches)) {
                $requestedModels[] = $matches[1];
            }

            if ($failCustomModel && str_contains($request->url(), 'models/gemini-missing-model:generateContent')) {
                return Http::response([
                    'error' => [
                        'code' => 404,
                        'message' => 'Model not found',
                    ],
                ], 404);
            }

            return Http::response(healthJourneyGeminiOkResponse(), 200);
        },
    ]);

    // 1. Starts untested with .env key: Content shows untested notice, switch cannot open, no HTTP sent
    expect($aiSettings->resolve()->origin)->toBe('env')
        ->and($health->status())->toBe(AiConnectionStatus::Untested)
        ->and($health->blocksJobs())->toBeFalse();

    $content = Livewire::test(SourceSettings::class)
        ->assertSet('auto_tagging', false)
        ->assertSee('Test your AI connection in')
        ->set('auto_tagging', true)
        ->assertSet('showAutoTaggingModal', false)
        ->assertSet('auto_tagging', false);

    Http::assertNothingSent();

    // 2. Owner tests connection in Settings > AI: becomes healthy, Content opens switch
    $ai = Livewire::test(AiSettingsComponent::class)
        ->call('testConnection')
        ->assertHasNoErrors()
        ->assertDispatched('ai-settings-updated')
        ->assertSee('Connection succeeded.');

    expect($health->status())->toBe(AiConnectionStatus::Healthy)
        ->and($requestedModels)->toBe(['gemini-2.5-flash-lite']);

    $firstFingerprint = AiConnectionCheck::where('provider', 'gemini')->value('fingerprint');
    expect($firstFingerprint)->toBeString()->toHaveLength(64);

    $content
        ->dispatch('ai-settings-updated')
        ->assertDontSee('Test your AI connection in')
        ->call('openAutoTaggingModal')
        ->assertSet('showAutoTaggingModal', true)
        ->call('confirmAutoTagging')
        ->assertSet('auto_tagging', true);

    // 3. Changing the model directly invalidates the old stored check (becomes untested)
    $aiSettings->save(AiProvider::Gemini, null, null, 'gemini-2.5-flash');
    expect($health->status())->toBe(AiConnectionStatus::Untested);

    // 4. Saving a new model in Settings > AI tests the new model and stores the new result
    $ai
        ->set('model', 'gemini-missing-model')
        ->call('save')
        ->assertHasNoErrors()
        ->assertDispatched('ai-settings-updated')
        ->assertSee('AI settings saved, but: Model was not found.');

    $secondFingerprint = AiConnectionCheck::where('provider', 'gemini')->value('fingerprint');
    expect($secondFingerprint)->not->toBe($firstFingerprint)
        ->and($health->status())->toBe(AiConnectionStatus::Failed)
        ->and($health->problem())->toBe(AiConnectionProblem::ModelNotFound)
        ->and($requestedModels)->toBe(['gemini-2.5-flash-lite', 'gemini-missing-model']);

    $content
        ->dispatch('ai-settings-updated')
        ->assertSet('auto_tagging', true)
        ->assertSee('AI is not working: Model was not found. Check');

    // 5. Clearing the model back to default retests and recovers to healthy
    $ai
        ->set('model', '')
        ->call('save')
        ->assertHasNoErrors()
        ->assertDispatched('ai-settings-updated')
        ->assertSee('AI settings saved. Connection succeeded.');

    expect($health->status())->toBe(AiConnectionStatus::Healthy)
        ->and($requestedModels)->toBe(['gemini-2.5-flash-lite', 'gemini-missing-model', 'gemini-2.5-flash-lite']);

    $content
        ->dispatch('ai-settings-updated')
        ->assertSet('auto_tagging', true)
        ->assertDontSee('AI is not working');
});
