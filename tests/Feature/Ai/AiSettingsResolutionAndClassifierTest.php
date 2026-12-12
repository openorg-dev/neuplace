<?php

declare(strict_types=1);

use App\Enums\AiProvider;
use App\Jobs\ClassifySourceJob;
use App\Livewire\Settings\AiSettings as AiSettingsComponent;
use App\Models\AiSetting;
use App\Models\Source;
use App\Models\User;
use App\Services\Ai\AiProviderConfig;
use App\Services\Ai\AiSettings;
use App\Services\Tagging\DTO\ClassificationInput;
use App\Services\Tagging\NewsletterPlatformPage;
use App\Services\Tagging\PrismSourceClassifier;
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

function fakeOpenAiSuccessResponse(string $topic = 'design', string $purpose = 'publication', string $model = 'gpt-6-luna'): array
{
    return [
        'id' => 'resp_test_1',
        'model' => $model,
        'status' => 'completed',
        'output' => [
            [
                'type' => 'message',
                'status' => 'completed',
                'role' => 'assistant',
                'content' => [
                    [
                        'type' => 'output_text',
                        'text' => json_encode([
                            'topic' => $topic,
                            'purpose' => $purpose,
                        ], JSON_THROW_ON_ERROR),
                    ],
                ],
            ],
        ],
        'usage' => [
            'input_tokens' => 12,
            'output_tokens' => 6,
        ],
    ];
}

function fakeAnthropicSuccessResponse(string $topic = 'design', string $purpose = 'publication', string $model = 'claude-haiku-5-5'): array
{
    return [
        'id' => 'msg_test_1',
        'type' => 'message',
        'role' => 'assistant',
        'model' => $model,
        'stop_reason' => 'tool_use',
        'content' => [
            [
                'type' => 'tool_use',
                'id' => 'toolu_test_1',
                'name' => 'output_structured_data',
                'input' => [
                    'topic' => $topic,
                    'purpose' => $purpose,
                ],
            ],
        ],
        'usage' => [
            'input_tokens' => 12,
            'output_tokens' => 6,
        ],
    ];
}

function fakeOllamaSuccessResponse(string $topic = 'design', string $purpose = 'publication', string $model = 'llama3.2:3b'): array
{
    return [
        'model' => $model,
        'message' => [
            'role' => 'assistant',
            'content' => json_encode([
                'topic' => $topic,
                'purpose' => $purpose,
            ], JSON_THROW_ON_ERROR),
        ],
        'done' => true,
        'done_reason' => 'stop',
        'prompt_eval_count' => 12,
        'eval_count' => 6,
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

function sampleYouTubeClassificationInput(): ClassificationInput
{
    return new ClassificationInput(
        name: 'Systems Engineering TV',
        domain: 'youtube.com',
        kind: 'youtube',
        description: 'Deep dives on compilers, kernels, and distributed systems.',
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

    // Nothing configured: defaults to Gemini
    $emptyConfig = $resolver->resolve();
    expect($resolver->activeProvider())->toBe(AiProvider::Gemini)
        ->and($resolver->isConfigured())->toBeFalse()
        ->and($emptyConfig->provider)->toBe(AiProvider::Gemini)
        ->and($emptyConfig->isConfigured())->toBeFalse()
        ->and($emptyConfig->apiKey)->toBeNull()
        ->and($emptyConfig->origin)->toBeNull()
        ->and($emptyConfig->model)->toBe('gemini-2.5-flash-lite')
        ->and(SourceClassificationDispatcher::isConfigured())->toBeFalse();

    // .env key configured applies to Gemini only
    config(['prism.providers.gemini.api_key' => 'fake-key-env-1234']);

    $envConfig = $resolver->resolve();
    expect($resolver->isConfigured())->toBeTrue()
        ->and($envConfig->apiKey)->toBe('fake-key-env-1234')
        ->and($envConfig->origin)->toBe('env')
        ->and($envConfig->model)->toBe('gemini-2.5-flash-lite')
        ->and($resolver->resolve(AiProvider::OpenAI)->isConfigured())->toBeFalse()
        ->and($resolver->resolve(AiProvider::OpenAI)->origin)->toBeNull()
        ->and($resolver->resolve(AiProvider::OpenAI)->model)->toBe('gpt-6-luna')
        ->and($resolver->resolve(AiProvider::Anthropic)->isConfigured())->toBeFalse()
        ->and($resolver->resolve(AiProvider::Anthropic)->model)->toBe('claude-haiku-5-5')
        ->and($resolver->resolve(AiProvider::Ollama)->isConfigured())->toBeFalse()
        ->and($resolver->resolve(AiProvider::Ollama)->model)->toBeNull()
        ->and(SourceClassificationDispatcher::isConfigured())->toBeTrue();

    // Settings key and model take precedence over .env
    $resolver->save(AiProvider::Gemini, 'fake-key-settings-5678', null, 'gemini-2.5-flash');

    $settingsConfig = $resolver->resolve();
    expect($resolver->isConfigured())->toBeTrue()
        ->and($settingsConfig->apiKey)->toBe('fake-key-settings-5678')
        ->and($settingsConfig->origin)->toBe('settings')
        ->and($settingsConfig->model)->toBe('gemini-2.5-flash');
});

it('resolves each active provider, preserves rows across switches, and keeps active provider on removal', function () {
    config([
        'prism.providers.gemini.api_key' => 'fake-key-env-gemini',
        'tagging.model' => 'gemini-2.5-flash-lite',
    ]);

    $resolver = app(AiSettings::class);

    // 1. Save Gemini with key and model
    $resolver->save(AiProvider::Gemini, 'fake-key-gem-1111', null, 'gemini-2.5-flash');
    expect($resolver->activeProvider())->toBe(AiProvider::Gemini)
        ->and($resolver->resolve()->apiKey)->toBe('fake-key-gem-1111')
        ->and($resolver->resolve()->model)->toBe('gemini-2.5-flash');

    // 2. Save OpenAI: becomes active, Gemini row preserved
    $resolver->save(AiProvider::OpenAI, 'fake-key-oai-2222', null, 'gpt-6-luna');
    expect($resolver->activeProvider())->toBe(AiProvider::OpenAI)
        ->and($resolver->isConfigured())->toBeTrue()
        ->and($resolver->resolve()->provider)->toBe(AiProvider::OpenAI)
        ->and($resolver->resolve()->apiKey)->toBe('fake-key-oai-2222')
        ->and($resolver->resolve()->model)->toBe('gpt-6-luna')
        ->and($resolver->state(AiProvider::OpenAI))->toMatchArray([
            'provider' => 'openai',
            'active' => true,
            'configured' => true,
            'origin' => 'settings',
            'model' => 'gpt-6-luna',
            'lastFour' => '2222',
            'hasEnvFallback' => false,
        ])
        ->and($resolver->state(AiProvider::Gemini))->toMatchArray([
            'provider' => 'gemini',
            'active' => false,
            'configured' => true,
            'origin' => 'settings',
            'lastFour' => '1111',
            'hasEnvFallback' => true,
        ]);

    // 3. Save Anthropic: becomes active
    $resolver->save(AiProvider::Anthropic, 'fake-key-ant-3333', null, 'claude-haiku-5-5');
    expect($resolver->activeProvider())->toBe(AiProvider::Anthropic)
        ->and($resolver->resolve()->apiKey)->toBe('fake-key-ant-3333')
        ->and($resolver->resolve()->model)->toBe('claude-haiku-5-5');

    // 4. Save Ollama: becomes active with url and model, no key
    $resolver->save(AiProvider::Ollama, null, 'http://ollama.local:11434', 'llama3.2:3b');
    $ollamaConfig = $resolver->resolve();
    expect($resolver->activeProvider())->toBe(AiProvider::Ollama)
        ->and($ollamaConfig->isConfigured())->toBeTrue()
        ->and($ollamaConfig->apiKey)->toBeNull()
        ->and($ollamaConfig->url)->toBe('http://ollama.local:11434')
        ->and($ollamaConfig->model)->toBe('llama3.2:3b');

    // 5. Removing an inactive provider (Anthropic) leaves Ollama active and working
    $resolver->remove(AiProvider::Anthropic);
    expect($resolver->activeProvider())->toBe(AiProvider::Ollama)
        ->and($resolver->isConfigured())->toBeTrue()
        ->and($resolver->resolve(AiProvider::Anthropic)->isConfigured())->toBeFalse()
        ->and($resolver->resolve(AiProvider::Anthropic)->apiKey)->toBeNull();

    // 6. Switching back to OpenAI with null key restores its stored key and model
    $resolver->save(AiProvider::OpenAI, null, null, 'gpt-6-luna');
    expect($resolver->activeProvider())->toBe(AiProvider::OpenAI)
        ->and($resolver->resolve()->apiKey)->toBe('fake-key-oai-2222')
        ->and($resolver->resolve()->model)->toBe('gpt-6-luna');

    // 7. Removing the active provider (OpenAI) clears it and does NOT activate another provider
    $resolver->remove(AiProvider::OpenAI);
    expect($resolver->activeProvider())->toBe(AiProvider::OpenAI)
        ->and($resolver->isConfigured())->toBeFalse()
        ->and($resolver->resolve()->apiKey)->toBeNull()
        ->and(AiSetting::where('is_active', true)->pluck('provider')->all())->toBe(['openai']);

    // 8. Saving Gemini empty after removing Gemini's stored key keeps its row and activates .env fallback
    $resolver->remove(AiProvider::Gemini);
    $resolver->save(AiProvider::Gemini, null, null, null);
    expect($resolver->activeProvider())->toBe(AiProvider::Gemini)
        ->and(AiSetting::where('provider', 'gemini')->exists())->toBeTrue()
        ->and($resolver->isConfigured())->toBeTrue()
        ->and($resolver->resolve()->origin)->toBe('env')
        ->and($resolver->resolve()->apiKey)->toBe('fake-key-env-gemini');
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
        'is_active' => true,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $loggedMessages = [];
    Log::listen(function ($event) use (&$loggedMessages): void {
        $loggedMessages[] = $event->message.' '.json_encode($event->context);
    });

    $resolver = app(AiSettings::class);
    $corruptedConfig = $resolver->resolve();

    expect($resolver->isConfigured())->toBeFalse()
        ->and($corruptedConfig->isConfigured())->toBeFalse()
        ->and($corruptedConfig->undecryptable)->toBeTrue()
        ->and($corruptedConfig->apiKey)->toBeNull()
        ->and(SourceClassificationDispatcher::isConfigured())->toBeFalse();

    // Classifier sends nothing and reports failure
    $classifyResult = app(PrismSourceClassifier::class)->classify(sampleClassificationInput(), $corruptedConfig);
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
        ->handle(app(PrismSourceClassifier::class), $platformPage, app(\App\Services\Ai\AiSettings::class));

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

    $recoveredConfig = $resolver->resolve();
    expect($resolver->isConfigured())->toBeTrue()
        ->and($recoveredConfig->origin)->toBe('settings')
        ->and($recoveredConfig->apiKey)->toBe('fake-key-recovered-7777');

    Http::fake([
        'https://generativelanguage.googleapis.com/*' => Http::response(fakeGeminiSuccessResponse(), 200),
    ]);

    $recoveredResult = app(PrismSourceClassifier::class)->classify(sampleClassificationInput(), $recoveredConfig);
    expect($recoveredResult->isFailure())->toBeFalse()
        ->and($recoveredResult->topic)->toBe('design');

    Http::assertSent(function (Request $request): bool {
        return $request->header('x-goog-api-key') === ['fake-key-recovered-7777'];
    });
});

it('sends the resolved Settings config to Gemini and respects an explicit config model override', function () {
    config([
        'prism.providers.gemini.api_key' => 'fake-key-env-ignored',
        'tagging.model' => 'gemini-2.5-flash-lite',
    ]);

    $resolver = app(AiSettings::class);
    $resolver->save(AiProvider::Gemini, 'fake-key-settings-1234', null, 'gemini-2.5-flash');

    Http::fake([
        'https://generativelanguage.googleapis.com/*' => Http::response(fakeGeminiSuccessResponse(), 200),
    ]);

    $classifier = app(PrismSourceClassifier::class);
    $config = $resolver->resolve();
    $result = $classifier->classify(sampleClassificationInput(), $config);

    expect($result->isFailure())->toBeFalse()
        ->and($result->topic)->toBe('design')
        ->and($classifier->identifier($config))->toBe('gemini:gemini-2.5-flash');

    Http::assertSent(function (Request $request): bool {
        $body = $request->data();

        return $request->header('x-goog-api-key') === ['fake-key-settings-1234']
            && str_contains($request->url(), 'models/gemini-2.5-flash:generateContent')
            && data_get($body, 'generationConfig.temperature') == 0
            && array_key_exists('temperature', data_get($body, 'generationConfig', []))
            && data_get($body, 'generationConfig.response_mime_type') === 'application/json'
            && is_array(data_get($body, 'generationConfig.response_schema.properties.topic'))
            && is_array(data_get($body, 'generationConfig.response_schema.properties.purpose'));
    });

    // Explicit config model override sends the overridden model
    $overrideConfig = new AiProviderConfig(
        provider: AiProvider::Gemini,
        apiKey: 'fake-key-settings-1234',
        url: null,
        model: 'gemini-2.5-pro',
        origin: 'settings',
        undecryptable: false,
    );
    $classifier->classify(sampleClassificationInput(), $overrideConfig);

    expect($classifier->identifier($overrideConfig))->toBe('gemini:gemini-2.5-pro');
    Http::assertSent(function (Request $request): bool {
        return $request->header('x-goog-api-key') === ['fake-key-settings-1234']
            && str_contains($request->url(), 'models/gemini-2.5-pro:generateContent');
    });
});

it('sends the expected URL, auth header, model, schema, and temperature rules for OpenAI, Anthropic, and Ollama', function () {
    $classifier = app(PrismSourceClassifier::class);
    $input = sampleClassificationInput();

    Http::fake([
        'https://api.openai.com/*' => Http::response(fakeOpenAiSuccessResponse('software_development', 'publication'), 200),
        'https://api.anthropic.com/*' => Http::response(fakeAnthropicSuccessResponse('design', 'company_updates'), 200),
        'http://ollama.local:11434/*' => Http::response(fakeOllamaSuccessResponse('science', 'institution'), 200),
    ]);

    // 1. OpenAI: Bearer auth, /v1/responses, no temperature, schema present
    $openAiConfig = new AiProviderConfig(
        provider: AiProvider::OpenAI,
        apiKey: 'fake-openai-key-1111',
        url: null,
        model: 'gpt-6-luna',
        origin: 'settings',
        undecryptable: false,
    );

    $openAiResult = $classifier->classify($input, $openAiConfig);
    expect($openAiResult->isFailure())->toBeFalse()
        ->and($openAiResult->topic)->toBe('software_development')
        ->and($openAiResult->purpose)->toBe('publication')
        ->and($classifier->identifier($openAiConfig))->toBe('openai:gpt-6-luna');

    Http::assertSent(function (Request $request): bool {
        if (! str_starts_with($request->url(), 'https://api.openai.com/v1/responses')) {
            return false;
        }

        $body = $request->data();
        // JSON mode carries the schema as text inside a message.
        $encodedBody = stripslashes(json_encode($body, JSON_THROW_ON_ERROR));

        return $request->header('Authorization') === ['Bearer fake-openai-key-1111']
            && ($body['model'] ?? null) === 'gpt-6-luna'
            && ! array_key_exists('temperature', $body)
            && str_contains($encodedBody, '"topic"')
            && str_contains($encodedBody, '"purpose"');
    });

    // 2. Anthropic: x-api-key, /v1/messages, no temperature, forced tool call with schema
    $anthropicConfig = new AiProviderConfig(
        provider: AiProvider::Anthropic,
        apiKey: 'fake-anthropic-key-2222',
        url: null,
        model: 'claude-haiku-5-5',
        origin: 'settings',
        undecryptable: false,
    );

    $anthropicResult = $classifier->classify($input, $anthropicConfig);
    expect($anthropicResult->isFailure())->toBeFalse()
        ->and($anthropicResult->topic)->toBe('design')
        ->and($anthropicResult->purpose)->toBe('company_updates')
        ->and($classifier->identifier($anthropicConfig))->toBe('anthropic:claude-haiku-5-5');

    Http::assertSent(function (Request $request): bool {
        if (! str_starts_with($request->url(), 'https://api.anthropic.com/v1/messages')) {
            return false;
        }

        $body = $request->data();

        return $request->header('x-api-key') === ['fake-anthropic-key-2222']
            && ($body['model'] ?? null) === 'claude-haiku-5-5'
            && ! array_key_exists('temperature', $body)
            && data_get($body, 'tool_choice') === ['type' => 'tool', 'name' => 'output_structured_data']
            && is_array(data_get($body, 'tools.0.input_schema.properties.topic'))
            && is_array(data_get($body, 'tools.0.input_schema.properties.purpose'));
    });

    // 3. Ollama: custom URL /api/chat, no auth header, temperature 0, schema in format
    $ollamaConfig = new AiProviderConfig(
        provider: AiProvider::Ollama,
        apiKey: null,
        url: 'http://ollama.local:11434',
        model: 'llama3.2:3b',
        origin: 'settings',
        undecryptable: false,
    );

    $ollamaResult = $classifier->classify($input, $ollamaConfig);
    expect($ollamaResult->isFailure())->toBeFalse()
        ->and($ollamaResult->topic)->toBe('science')
        ->and($ollamaResult->purpose)->toBe('institution')
        ->and($classifier->identifier($ollamaConfig))->toBe('ollama:llama3.2:3b');

    Http::assertSent(function (Request $request): bool {
        if ($request->url() !== 'http://ollama.local:11434/api/chat') {
            return false;
        }

        $body = $request->data();

        return ! $request->hasHeader('Authorization')
            && ($body['model'] ?? null) === 'llama3.2:3b'
            && ($body['stream'] ?? null) === false
            && array_key_exists('temperature', data_get($body, 'options', []))
            && data_get($body, 'options.temperature') == 0
            && is_array(data_get($body, 'format.properties.topic'))
            && is_array(data_get($body, 'format.properties.purpose'));
    });
});

it('disables HTTP redirects on classifier requests for every provider', function (AiProviderConfig $config) {
    $classifier = app(PrismSourceClassifier::class);
    $clientOptions = $classifier->requestFor(sampleClassificationInput(), $config)
        ->toRequest()
        ->clientOptions();

    expect($clientOptions)->toHaveKey('allow_redirects')
        ->and($clientOptions['allow_redirects'])->toBeFalse();
})->with([
    'gemini' => [fn () => new AiProviderConfig(AiProvider::Gemini, 'fake-key-1', null, 'gemini-2.5-flash', 'settings', false)],
    'openai' => [fn () => new AiProviderConfig(AiProvider::OpenAI, 'fake-key-2', null, 'gpt-6-luna', 'settings', false)],
    'anthropic' => [fn () => new AiProviderConfig(AiProvider::Anthropic, 'fake-key-3', null, 'claude-haiku-5-5', 'settings', false)],
    'ollama' => [fn () => new AiProviderConfig(AiProvider::Ollama, null, 'http://ollama.local:11434', 'llama3.2:3b', 'settings', false)],
]);

it('treats unknown and out-of-list values as a successful no-topic result, and fails only when both raw keys are missing', function () {
    $classifier = app(PrismSourceClassifier::class);
    $config = new AiProviderConfig(
        provider: AiProvider::OpenAI,
        apiKey: 'fake-openai-key-9999',
        url: null,
        model: 'gpt-6-luna',
        origin: 'settings',
        undecryptable: false,
    );

    Http::fake([
        'https://api.openai.com/*' => Http::sequence()
            ->push(fakeOpenAiSuccessResponse('unknown', 'unknown'), 200)
            ->push(fakeOpenAiSuccessResponse('invented_topic', 'invented_purpose'), 200)
            ->push([
                'id' => 'resp_missing_keys',
                'model' => 'gpt-6-luna',
                'status' => 'completed',
                'output' => [[
                    'type' => 'message',
                    'status' => 'completed',
                    'role' => 'assistant',
                    'content' => [[
                        'type' => 'output_text',
                        'text' => json_encode(['unrelated' => 'value'], JSON_THROW_ON_ERROR),
                    ]],
                ]],
                'usage' => ['input_tokens' => 10, 'output_tokens' => 4],
            ], 200),
    ]);

    // 1. Both 'unknown' -> valid successful no-topic result
    $unknownResult = $classifier->classify(sampleClassificationInput(), $config);
    expect($unknownResult->isFailure())->toBeFalse()
        ->and($unknownResult->topic)->toBeNull()
        ->and($unknownResult->purpose)->toBeNull();

    // 2. Out-of-vocabulary values -> normalized to null, still successful
    $outOfListResult = $classifier->classify(sampleClassificationInput(), $config);
    expect($outOfListResult->isFailure())->toBeFalse()
        ->and($outOfListResult->topic)->toBeNull()
        ->and($outOfListResult->purpose)->toBeNull();

    // 3. Raw 'topic' and 'purpose' keys both missing -> failure
    $missingKeysResult = $classifier->classify(sampleClassificationInput(), $config);
    expect($missingKeysResult->isFailure())->toBeTrue();
});

it('classifies a YouTube source with each provider', function (AiProviderConfig $config, string $urlPattern, array $fakeBody) {
    Http::fake([
        $urlPattern => Http::response($fakeBody, 200),
    ]);

    $classifier = app(PrismSourceClassifier::class);
    $result = $classifier->classify(sampleYouTubeClassificationInput(), $config);

    expect($result->isFailure())->toBeFalse()
        ->and($result->topic)->toBe('software_development')
        ->and($result->purpose)->toBe('publication');

    Http::assertSentCount(1);
    Http::assertSent(function (Request $request): bool {
        $encoded = json_encode($request->data(), JSON_THROW_ON_ERROR);

        return str_contains($encoded, 'Systems Engineering TV')
            && str_contains($encoded, 'Deep dives on compilers, kernels, and distributed systems.');
    });
})->with([
    'gemini' => [
        fn () => new AiProviderConfig(AiProvider::Gemini, 'fake-gem-yt', null, 'gemini-2.5-flash', 'settings', false),
        'https://generativelanguage.googleapis.com/*',
        fakeGeminiSuccessResponse('software_development', 'publication'),
    ],
    'openai' => [
        fn () => new AiProviderConfig(AiProvider::OpenAI, 'fake-oai-yt', null, 'gpt-6-luna', 'settings', false),
        'https://api.openai.com/*',
        fakeOpenAiSuccessResponse('software_development', 'publication'),
    ],
    'anthropic' => [
        fn () => new AiProviderConfig(AiProvider::Anthropic, 'fake-ant-yt', null, 'claude-haiku-5-5', 'settings', false),
        'https://api.anthropic.com/*',
        fakeAnthropicSuccessResponse('software_development', 'publication'),
    ],
    'ollama' => [
        fn () => new AiProviderConfig(AiProvider::Ollama, null, 'http://ollama.local:11434', 'llama3.2:3b', 'settings', false),
        'http://ollama.local:11434/*',
        fakeOllamaSuccessResponse('software_development', 'publication'),
    ],
]);

it('uses the .env key when Settings has no key', function () {
    config([
        'prism.providers.gemini.api_key' => 'fake-key-env-4321',
        'tagging.model' => 'gemini-2.5-flash-lite',
    ]);

    Http::fake([
        'https://generativelanguage.googleapis.com/*' => Http::response(fakeGeminiSuccessResponse(), 200),
    ]);

    $config = app(AiSettings::class)->resolve();
    $result = app(PrismSourceClassifier::class)->classify(sampleClassificationInput(), $config);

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

    $resolver = app(AiSettings::class);
    $resolver->save(AiProvider::Gemini, 'fake-key-first-1111', null, 'gemini-2.5-flash-lite');

    $observedKeys = [];
    Http::fake([
        'https://generativelanguage.googleapis.com/*' => function (Request $request) use (&$observedKeys) {
            $observedKeys[] = $request->header('x-goog-api-key')[0] ?? null;

            return Http::response(fakeGeminiSuccessResponse(), 200);
        },
    ]);

    $classifier = app(PrismSourceClassifier::class);

    $first = $classifier->classify(sampleClassificationInput(), $resolver->resolve());
    expect($first->isFailure())->toBeFalse();

    // Update the stored key in the database within the same PHP process
    $resolver->save(AiProvider::Gemini, 'fake-key-second-2222', null, 'gemini-2.5-flash-lite');

    $second = $classifier->classify(sampleClassificationInput(), $resolver->resolve());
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
        ->handle(app(PrismSourceClassifier::class), $platformPage, app(\App\Services\Ai\AiSettings::class));

    Http::assertNothingSent();

    expect($source->fresh()->status_tagging)->toBe(Source::STATUS_PENDING)
        ->and($source->fresh()->topic)->toBeNull()
        ->and($loggedMessages)->not->toBeEmpty();
});

it('treats non-string values from a provider as no topic instead of crashing the job', function () {
    Http::fake([
        'https://api.anthropic.com/*' => Http::response([
            'id' => 'msg_list',
            'type' => 'message',
            'role' => 'assistant',
            'model' => 'claude-haiku-5-5',
            'stop_reason' => 'tool_use',
            'content' => [[
                'type' => 'tool_use',
                'id' => 'toolu_list',
                'name' => 'output_structured_data',
                'input' => ['topic' => ['design', 'arts'], 'purpose' => 7],
            ]],
            'usage' => ['input_tokens' => 10, 'output_tokens' => 5],
        ], 200),
    ]);

    $result = app(PrismSourceClassifier::class)->classify(
        sampleClassificationInput(),
        new AiProviderConfig(AiProvider::Anthropic, 'fake-key-list-1', null, 'claude-haiku-5-5', 'settings', false),
    );

    expect($result->isFailure())->toBeFalse()
        ->and($result->topic)->toBeNull()
        ->and($result->purpose)->toBeNull();
});
