<?php

declare(strict_types=1);

use App\Jobs\ClassifySourceJob;
use App\Livewire\Settings\AiSettings as AiSettingsComponent;
use App\Models\AiSetting;
use App\Models\Source;
use App\Models\User;
use App\Services\Ai\AiSettings;
use App\Services\Tagging\DTO\ClassificationInput;
use App\Services\Tagging\GeminiSourceClassifier;
use App\Services\Tagging\NewsletterPlatformPage;
use App\Services\Tagging\SourceClassificationDispatcher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Livewire\Livewire;

uses(RefreshDatabase::class);

function fakeGeminiSuccessResponse(string $topic = 'design', string $purpose = 'publication'): array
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
            'promptTokenCount' => 12,
            'candidatesTokenCount' => 6,
        ],
    ];
}

function sampleClassificationInput(): ClassificationInput
{
    return new ClassificationInput(
        name: 'Design Systems Weekly',
        domain: 'designsystems.example.com',
        kind: 'newsletter',
        description: 'A weekly newsletter about design systems and component libraries.',
    );
}

beforeEach(function () {
    Http::preventStrayRequests();
});

it('resolves key and model with Settings precedence over .env and falls back cleanly', function () {
    config([
        'prism.providers.gemini.api_key' => '',
        'tagging.model' => 'gemini-2.5-flash-lite',
    ]);

    $resolver = app(AiSettings::class);

    // Nothing configured
    expect($resolver->isConfigured())->toBeFalse()
        ->and($resolver->apiKey())->toBeNull()
        ->and($resolver->origin())->toBeNull()
        ->and($resolver->model())->toBe('gemini-2.5-flash-lite')
        ->and(SourceClassificationDispatcher::isConfigured())->toBeFalse();

    // .env key configured
    config(['prism.providers.gemini.api_key' => 'fake-key-env-1234']);

    expect($resolver->isConfigured())->toBeTrue()
        ->and($resolver->apiKey())->toBe('fake-key-env-1234')
        ->and($resolver->origin())->toBe('env')
        ->and($resolver->model())->toBe('gemini-2.5-flash-lite')
        ->and(SourceClassificationDispatcher::isConfigured())->toBeTrue();

    // Settings key and model take precedence over .env
    AiSetting::create([
        'provider' => 'gemini',
        'api_key' => 'fake-key-settings-5678',
        'model' => 'gemini-2.5-flash',
    ]);

    expect($resolver->isConfigured())->toBeTrue()
        ->and($resolver->apiKey())->toBe('fake-key-settings-5678')
        ->and($resolver->origin())->toBe('settings')
        ->and($resolver->model())->toBe('gemini-2.5-flash');
});

it('treats an undecryptable stored key as not configured, stops classifier and job, prompts for a new key, and recovers on save', function () {
    config([
        'prism.providers.gemini.api_key' => 'fake-key-env-fallback',
        'tagging.model' => 'gemini-2.5-flash-lite',
    ]);

    $owner = User::factory()->create(['email' => 'owner@example.com', 'email_verified_at' => now(), 'preferences' => ['auto_tagging' => true]]);
    allowCeUser($owner);
    $this->actingAs($owner);

    $corruptedPayload = 'not-a-valid-encrypted-payload-secret-marker';

    DB::table('ai_settings')->insert([
        'provider' => 'gemini',
        'api_key' => $corruptedPayload,
        'model' => null,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $loggedMessages = [];
    Log::listen(function ($event) use (&$loggedMessages): void {
        $loggedMessages[] = $event->message.' '.json_encode($event->context);
    });

    $resolver = app(AiSettings::class);

    expect($resolver->isConfigured())->toBeFalse()
        ->and($resolver->apiKey())->toBeNull()
        ->and(SourceClassificationDispatcher::isConfigured())->toBeFalse();

    // Classifier sends nothing and reports failure
    $classifyResult = app(GeminiSourceClassifier::class)->classify(sampleClassificationInput());
    expect($classifyResult->isFailure())->toBeTrue();
    Http::assertNothingSent();

    // Queued job sends nothing and does not mark the source failed
    $source = Source::factory()->create([
        'source_name' => 'Corrupted Key Source',
        'primary_domain' => 'corrupted.example.com',
        'description' => 'Should not trigger an outbound request.',
        'status_meta' => Source::STATUS_SUCCESS,
        'status_tagging' => Source::STATUS_PENDING,
        'topic' => null,
    ]);

    $platformPage = new class extends NewsletterPlatformPage
    {
        public function fetchDescription(string $senderEmail): ?string
        {
            return null;
        }
    };

    (new ClassifySourceJob($source->id, $owner->id))
        ->handle(app(GeminiSourceClassifier::class), $platformPage);

    Http::assertNothingSent();
    expect($source->fresh()->status_tagging)->toBe(Source::STATUS_PENDING);

    // Logs recorded the issue without leaking the corrupted value or .env key
    expect($loggedMessages)->not->toBeEmpty();
    foreach ($loggedMessages as $entry) {
        expect($entry)->not->toContain($corruptedPayload)
            ->and($entry)->not->toContain('fake-key-env-fallback');
    }

    // Settings > AI screen tells the owner a new key is needed
    $screen = Livewire::test(AiSettingsComponent::class)
        ->assertOk()
        ->assertDontSee($corruptedPayload)
        ->assertDontSee('fake-key-env-fallback');

    expect($screen->html())->toMatch('/new.*key|key.*again|re-enter|cannot be (read|decrypted)|could not be (read|decrypted)/i');

    // Saving a new key recovers configuration and is used by the classifier
    $screen
        ->set('apiKey', 'fake-key-recovered-7777')
        ->call('save')
        ->assertHasNoErrors()
        ->assertDispatched('ai-settings-updated')
        ->assertSet('apiKey', '');

    expect($resolver->isConfigured())->toBeTrue()
        ->and($resolver->origin())->toBe('settings')
        ->and($resolver->apiKey())->toBe('fake-key-recovered-7777');

    Http::fake([
        'https://generativelanguage.googleapis.com/*' => Http::response(fakeGeminiSuccessResponse(), 200),
    ]);

    $recoveredResult = app(GeminiSourceClassifier::class)->classify(sampleClassificationInput());
    expect($recoveredResult->isFailure())->toBeFalse()
        ->and($recoveredResult->topic)->toBe('design');

    Http::assertSent(function (Request $request): bool {
        return $request->header('x-goog-api-key') === ['fake-key-recovered-7777'];
    });
});

it('sends the Settings key and model to Gemini and respects an explicit constructor model override', function () {
    config([
        'prism.providers.gemini.api_key' => 'fake-key-env-ignored',
        'tagging.model' => 'gemini-2.5-flash-lite',
    ]);

    AiSetting::create([
        'provider' => 'gemini',
        'api_key' => 'fake-key-settings-1234',
        'model' => 'gemini-2.5-flash',
    ]);

    Http::fake([
        'https://generativelanguage.googleapis.com/*' => Http::response(fakeGeminiSuccessResponse(), 200),
    ]);

    $result = app(GeminiSourceClassifier::class)->classify(sampleClassificationInput());

    expect($result->isFailure())->toBeFalse()
        ->and($result->topic)->toBe('design');

    Http::assertSent(function (Request $request): bool {
        return $request->header('x-goog-api-key') === ['fake-key-settings-1234']
            && str_contains($request->url(), 'models/gemini-2.5-flash:generateContent');
    });

    // Explicit constructor model still wins over Settings model
    $overrideClassifier = app()->make(GeminiSourceClassifier::class, ['model' => 'gemini-2.5-pro']);
    $overrideClassifier->classify(sampleClassificationInput());

    Http::assertSent(function (Request $request): bool {
        return $request->header('x-goog-api-key') === ['fake-key-settings-1234']
            && str_contains($request->url(), 'models/gemini-2.5-pro:generateContent');
    });
});

it('uses the .env key when Settings has no key', function () {
    config([
        'prism.providers.gemini.api_key' => 'fake-key-env-4321',
        'tagging.model' => 'gemini-2.5-flash-lite',
    ]);

    Http::fake([
        'https://generativelanguage.googleapis.com/*' => Http::response(fakeGeminiSuccessResponse(), 200),
    ]);

    $result = app(GeminiSourceClassifier::class)->classify(sampleClassificationInput());

    expect($result->isFailure())->toBeFalse()
        ->and($result->topic)->toBe('design');

    Http::assertSent(function (Request $request): bool {
        return $request->header('x-goog-api-key') === ['fake-key-env-4321']
            && str_contains($request->url(), 'models/gemini-2.5-flash-lite:generateContent');
    });
});

it('picks up a new key between two classifications in the same process without caching', function () {
    config([
        'prism.providers.gemini.api_key' => '',
        'tagging.model' => 'gemini-2.5-flash-lite',
    ]);

    $setting = AiSetting::create([
        'provider' => 'gemini',
        'api_key' => 'fake-key-first-1111',
        'model' => 'gemini-2.5-flash-lite',
    ]);

    $observedKeys = [];
    Http::fake([
        'https://generativelanguage.googleapis.com/*' => function (Request $request) use (&$observedKeys) {
            $observedKeys[] = $request->header('x-goog-api-key')[0] ?? null;

            return Http::response(fakeGeminiSuccessResponse(), 200);
        },
    ]);

    $classifier = app(GeminiSourceClassifier::class);

    $first = $classifier->classify(sampleClassificationInput());
    expect($first->isFailure())->toBeFalse();

    // Update the stored key in the database within the same PHP process
    $setting->update(['api_key' => 'fake-key-second-2222']);

    $second = $classifier->classify(sampleClassificationInput());
    expect($second->isFailure())->toBeFalse()
        ->and($observedKeys)->toBe(['fake-key-first-1111', 'fake-key-second-2222']);
});

it('stops a queued ClassifySourceJob cleanly without outbound requests or failure when the key was removed', function () {
    config(['prism.providers.gemini.api_key' => '']);

    $user = User::factory()->create(['preferences' => ['auto_tagging' => true]]);
    $source = Source::factory()->create([
        'source_name' => 'Queued Newsletter',
        'primary_domain' => 'queued.example.com',
        'description' => 'Queued for classification before key removal.',
        'status_meta' => Source::STATUS_SUCCESS,
        'status_tagging' => Source::STATUS_PENDING,
        'topic' => null,
    ]);

    $platformPage = new class extends NewsletterPlatformPage
    {
        public function fetchDescription(string $senderEmail): ?string
        {
            return null;
        }
    };

    $loggedMessages = [];
    Log::listen(function ($event) use (&$loggedMessages): void {
        $loggedMessages[] = $event->message;
    });

    (new ClassifySourceJob($source->id, $user->id))
        ->handle(app(GeminiSourceClassifier::class), $platformPage);

    Http::assertNothingSent();

    expect($source->fresh()->status_tagging)->toBe(Source::STATUS_PENDING)
        ->and($source->fresh()->topic)->toBeNull()
        ->and($loggedMessages)->not->toBeEmpty();
});
