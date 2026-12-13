<?php

declare(strict_types=1);

use App\Enums\AiProvider;
use App\Livewire\Settings\AiSettings as AiSettingsComponent;
use App\Models\AiSetting;
use App\Models\User;
use App\Services\Ai\AiSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Livewire\Livewire;

uses(RefreshDatabase::class);

function fakeGeminiTestOkResponse(string $topic = 'software_development', string $purpose = 'publication'): array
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

function fakeOpenAiTestOkResponse(string $topic = 'software_development', string $purpose = 'publication', string $model = 'gpt-6-luna'): array
{
    return [
        'id' => 'resp_conn_1',
        'model' => $model,
        'status' => 'completed',
        'output' => [[
            'type' => 'message',
            'status' => 'completed',
            'role' => 'assistant',
            'content' => [[
                'type' => 'output_text',
                'text' => json_encode(['topic' => $topic, 'purpose' => $purpose], JSON_THROW_ON_ERROR),
            ]],
        ]],
        'usage' => ['input_tokens' => 10, 'output_tokens' => 5],
    ];
}

function fakeAnthropicTestOkResponse(string $topic = 'software_development', string $purpose = 'publication', string $model = 'claude-haiku-5-5'): array
{
    return [
        'id' => 'msg_conn_1',
        'type' => 'message',
        'role' => 'assistant',
        'model' => $model,
        'stop_reason' => 'tool_use',
        'content' => [[
            'type' => 'tool_use',
            'id' => 'toolu_conn_1',
            'name' => 'output_structured_data',
            'input' => ['topic' => $topic, 'purpose' => $purpose],
        ]],
        'usage' => ['input_tokens' => 10, 'output_tokens' => 5],
    ];
}

function fakeOllamaTestOkResponse(string $topic = 'software_development', string $purpose = 'publication', string $model = 'llama3.2:3b'): array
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

beforeEach(function () {
    Http::preventStrayRequests();
    config([
        'prism.providers.gemini.api_key' => '',
        'tagging.model' => 'gemini-2.5-flash-lite',
    ]);
});

it('tests the connection with a typed key without saving it and keeps the typed key in the field', function () {
    $owner = User::factory()->create(['email' => 'owner@example.com', 'email_verified_at' => now()]);
    allowCeUser($owner);
    $this->actingAs($owner);

    Http::fake([
        'https://generativelanguage.googleapis.com/*' => Http::response(fakeGeminiTestOkResponse(), 200),
    ]);

    $typedKey = 'fake-key-test-1234';

    $logged = [];
    Log::listen(function ($event) use (&$logged): void {
        $logged[] = $event->message.' '.json_encode($event->context);
    });

    Livewire::test(AiSettingsComponent::class)
        ->set('apiKey', $typedKey)
        ->call('testConnection')
        ->assertHasNoErrors()
        ->assertSee('Connection succeeded.')
        ->assertSet('apiKey', $typedKey);

    Http::assertSentCount(1);
    Http::assertSent(function (Request $request) use ($typedKey): bool {
        return $request->header('x-goog-api-key') === [$typedKey]
            && str_contains($request->url(), 'models/gemini-2.5-flash-lite:generateContent');
    });

    // Testing a typed key does not persist it
    expect(AiSetting::where('provider', 'gemini')->exists())->toBeFalse();

    foreach ($logged as $entry) {
        expect($entry)->not->toContain($typedKey);
    }
});

it('tests OpenAI, Anthropic, and Ollama connections with the real classification request shape without persisting', function () {
    $owner = User::factory()->create(['email' => 'owner@example.com', 'email_verified_at' => now()]);
    allowCeUser($owner);
    $this->actingAs($owner);

    Http::fake([
        'https://api.openai.com/*' => Http::response(fakeOpenAiTestOkResponse(), 200),
        'https://api.anthropic.com/*' => Http::response(fakeAnthropicTestOkResponse(), 200),
        'http://ollama.local:11434/*' => Http::response(fakeOllamaTestOkResponse(), 200),
    ]);

    // OpenAI
    Livewire::test(AiSettingsComponent::class)
        ->set('provider', 'openai')
        ->set('apiKey', 'fake-openai-conn-1111')
        ->call('testConnection')
        ->assertHasNoErrors()
        ->assertSee('Connection succeeded.')
        ->assertSet('apiKey', 'fake-openai-conn-1111');

    // Anthropic
    Livewire::test(AiSettingsComponent::class)
        ->set('provider', 'anthropic')
        ->set('apiKey', 'fake-anthropic-conn-2222')
        ->call('testConnection')
        ->assertHasNoErrors()
        ->assertSee('Connection succeeded.')
        ->assertSet('apiKey', 'fake-anthropic-conn-2222');

    // Ollama
    Livewire::test(AiSettingsComponent::class)
        ->set('provider', 'ollama')
        ->set('url', 'http://ollama.local:11434')
        ->set('model', 'llama3.2:3b')
        ->call('testConnection')
        ->assertHasNoErrors()
        ->assertSee('Connection succeeded.');

    expect(AiSetting::count())->toBe(0);
    Http::assertSentCount(3);

    Http::assertSent(fn (Request $r): bool => str_starts_with($r->url(), 'https://api.openai.com/v1/responses')
        && $r->header('Authorization') === ['Bearer fake-openai-conn-1111']
        && ! array_key_exists('temperature', $r->data()));

    Http::assertSent(fn (Request $r): bool => str_starts_with($r->url(), 'https://api.anthropic.com/v1/messages')
        && $r->header('x-api-key') === ['fake-anthropic-conn-2222']
        && ! array_key_exists('temperature', $r->data())
        && data_get($r->data(), 'tool_choice.name') === 'output_structured_data');

    Http::assertSent(fn (Request $r): bool => $r->url() === 'http://ollama.local:11434/api/chat'
        && ! $r->hasHeader('Authorization')
        && data_get($r->data(), 'options.temperature') == 0
        && ($r->data()['model'] ?? null) === 'llama3.2:3b');
});

it('tests the connection with the effective stored key when the input field is empty', function () {
    $owner = User::factory()->create(['email' => 'owner@example.com', 'email_verified_at' => now()]);
    allowCeUser($owner);
    $this->actingAs($owner);

    $storedKey = 'fake-key-stored-5678';
    app(AiSettings::class)->save(AiProvider::Gemini, $storedKey, null, 'gemini-2.5-flash');

    Http::fake([
        'https://generativelanguage.googleapis.com/*' => Http::response(fakeGeminiTestOkResponse(), 200),
    ]);

    Livewire::test(AiSettingsComponent::class)
        ->set('apiKey', '')
        ->call('testConnection')
        ->assertHasNoErrors()
        ->assertSee('Connection succeeded.')
        ->assertSet('apiKey', '')
        ->assertDontSee($storedKey);

    Http::assertSentCount(1);
    Http::assertSent(function (Request $request) use ($storedKey): bool {
        return $request->header('x-goog-api-key') === [$storedKey]
            && str_contains($request->url(), 'models/gemini-2.5-flash:generateContent');
    });
});

it('handles a rejected key with a fixed message without leaking the raw provider response or logging the key', function () {
    $owner = User::factory()->create(['email' => 'owner@example.com', 'email_verified_at' => now()]);
    allowCeUser($owner);
    $this->actingAs($owner);

    $badKey = 'fake-key-rejected-9999';
    $rawLeak = 'RAW_GOOGLE_INVALID_KEY_INTERNAL_DETAIL';

    Http::fake([
        'https://generativelanguage.googleapis.com/*' => Http::response([
            'error' => [
                'code' => 403,
                'message' => $rawLeak.' '.$badKey,
                'status' => 'PERMISSION_DENIED',
            ],
        ], 403),
    ]);

    $logged = [];
    Log::listen(function ($event) use (&$logged): void {
        $logged[] = $event->message.' '.json_encode($event->context);
    });

    Livewire::test(AiSettingsComponent::class)
        ->set('apiKey', $badKey)
        ->call('testConnection')
        ->assertOk()
        ->assertSee('API key was rejected.')
        ->assertSet('apiKey', $badKey)
        ->assertDontSee($rawLeak);

    Http::assertSentCount(1);

    foreach ($logged as $entry) {
        expect($entry)->not->toContain($badKey);
    }
});

it('maps HTTP 400 to provider rejection and 401 or Gemini invalid-key 400 to API key rejection', function (string $provider, string $urlPattern, int $status, array $body, string $expectedMessage) {
    $owner = User::factory()->create(['email' => 'owner@example.com', 'email_verified_at' => now()]);
    allowCeUser($owner);
    $this->actingAs($owner);

    Http::fake([
        $urlPattern => Http::response($body, $status),
    ]);

    $component = Livewire::test(AiSettingsComponent::class)
        ->set('provider', $provider);

    if ($provider === 'ollama') {
        $component->set('url', 'http://ollama.local:11434')->set('model', 'llama3.2:3b');
    } else {
        $component->set('apiKey', 'fake-key-err-1234');
    }

    $component
        ->call('testConnection')
        ->assertOk()
        ->assertSee($expectedMessage)
        ->assertDontSee('RAW_UPSTREAM_DETAIL');
})->with([
    'openai 400' => [
        'openai',
        'https://api.openai.com/*',
        400,
        ['error' => ['message' => 'RAW_UPSTREAM_DETAIL bad parameter']],
        'The provider rejected the request.',
    ],
    'anthropic 400' => [
        'anthropic',
        'https://api.anthropic.com/*',
        400,
        ['error' => ['type' => 'invalid_request_error', 'message' => 'RAW_UPSTREAM_DETAIL']],
        'The provider rejected the request.',
    ],
    'openai 401' => [
        'openai',
        'https://api.openai.com/*',
        401,
        ['error' => ['message' => 'RAW_UPSTREAM_DETAIL unauthorized']],
        'API key was rejected.',
    ],
    'anthropic 401' => [
        'anthropic',
        'https://api.anthropic.com/*',
        401,
        ['error' => ['type' => 'authentication_error', 'message' => 'RAW_UPSTREAM_DETAIL']],
        'API key was rejected.',
    ],
    'gemini 400 for another reason' => [
        'gemini',
        'https://generativelanguage.googleapis.com/*',
        400,
        ['error' => ['code' => 400, 'message' => 'RAW_UPSTREAM_DETAIL', 'status' => 'FAILED_PRECONDITION']],
        'The provider rejected the request.',
    ],
    'gemini 400 invalid api key' => [
        'gemini',
        'https://generativelanguage.googleapis.com/*',
        400,
        ['error' => ['code' => 400, 'message' => 'API key not valid. RAW_UPSTREAM_DETAIL', 'status' => 'INVALID_ARGUMENT', 'details' => [['reason' => 'API_KEY_INVALID']]]],
        'API key was rejected.',
    ],
]);

it('handles an unreachable provider with a fixed message naming the selected provider without leaking details', function (string $provider, string $urlPattern, string $expectedMessage) {
    $owner = User::factory()->create(['email' => 'owner@example.com', 'email_verified_at' => now()]);
    allowCeUser($owner);
    $this->actingAs($owner);

    $typedKey = 'fake-key-unreachable-3456';
    $rawExceptionDetail = 'cURL error 28: RAW_NETWORK_SOCKET_DETAIL';

    Http::fake([
        $urlPattern => function () use ($rawExceptionDetail): never {
            throw new ConnectionException($rawExceptionDetail);
        },
    ]);

    $logged = [];
    Log::listen(function ($event) use (&$logged): void {
        $logged[] = $event->message.' '.json_encode($event->context);
    });

    $component = Livewire::test(AiSettingsComponent::class)
        ->set('provider', $provider);

    if ($provider === 'ollama') {
        $component->set('url', 'http://ollama.local:11434')->set('model', 'llama3.2:3b');
    } else {
        $component->set('apiKey', $typedKey);
    }

    $component
        ->call('testConnection')
        ->assertOk()
        ->assertSee($expectedMessage)
        ->assertDontSee($rawExceptionDetail);

    if ($provider !== 'ollama') {
        $component->assertSet('apiKey', $typedKey);
    }

    foreach ($logged as $entry) {
        expect($entry)->not->toContain($typedKey);
    }
})->with([
    'gemini' => ['gemini', 'https://generativelanguage.googleapis.com/*', 'Could not reach Google Gemini.'],
    'openai' => ['openai', 'https://api.openai.com/*', 'Could not reach OpenAI.'],
    'anthropic' => ['anthropic', 'https://api.anthropic.com/*', 'Could not reach Anthropic.'],
    'ollama' => ['ollama', 'http://ollama.local:11434/*', 'Could not reach Ollama.'],
]);

it('reports a wrong address when Ollama responds with a redirect that causes a TypeError', function () {
    $owner = User::factory()->create(['email' => 'owner@example.com', 'email_verified_at' => now()]);
    allowCeUser($owner);
    $this->actingAs($owner);

    Http::fake([
        'http://ollama.local:11434/*' => Http::response('', 302, ['Location' => 'https://other.example.com/api/chat']),
    ]);

    $component = Livewire::test(AiSettingsComponent::class)
        ->set('provider', 'ollama')
        ->set('url', 'http://ollama.local:11434')
        ->set('model', 'llama3.2:3b')
        ->call('testConnection')
        ->assertOk()
        ->assertDontSee('Connection succeeded.');

    $component->assertSee('Wrong Ollama address.');
});

it('fails the connection test when the model returns values outside the closed vocabulary', function () {
    $owner = User::factory()->create(['email' => 'owner@example.com', 'email_verified_at' => now()]);
    allowCeUser($owner);
    $this->actingAs($owner);

    Http::fake([
        'https://api.openai.com/*' => Http::response(fakeOpenAiTestOkResponse('unknown', 'unknown'), 200),
    ]);

    Livewire::test(AiSettingsComponent::class)
        ->set('provider', 'openai')
        ->set('apiKey', 'fake-openai-vocab-1234')
        ->call('testConnection')
        ->assertOk()
        ->assertDontSee('Connection succeeded.');
});

it('handles model not found and provider quota responses with fixed messages without leaking raw provider details', function (int $status, string $rawLeak, string $expectedMessage) {
    $owner = User::factory()->create(['email' => 'owner@example.com', 'email_verified_at' => now()]);
    allowCeUser($owner);
    $this->actingAs($owner);

    $typedKey = 'fake-key-status-'.$status;

    Http::fake([
        'https://generativelanguage.googleapis.com/*' => Http::response([
            'error' => [
                'code' => $status,
                'message' => $rawLeak,
            ],
        ], $status),
    ]);

    Livewire::test(AiSettingsComponent::class)
        ->set('apiKey', $typedKey)
        ->call('testConnection')
        ->assertOk()
        ->assertSee($expectedMessage)
        ->assertSet('apiKey', $typedKey)
        ->assertDontSee($rawLeak);

    Http::assertSentCount(1);
})->with([
    'model not found' => [404, 'RAW_MODEL_NOT_FOUND_UPSTREAM_DETAIL', 'Model was not found.'],
    'quota exceeded' => [429, 'RAW_QUOTA_EXCEEDED_UPSTREAM_DETAIL', 'Quota or rate limit exceeded.'],
]);

it('rate limits testConnection to 5 attempts per minute and sends no further HTTP requests', function () {
    $owner = User::factory()->create(['email' => 'owner@example.com', 'email_verified_at' => now()]);
    allowCeUser($owner);
    $this->actingAs($owner);

    Http::fake([
        'https://generativelanguage.googleapis.com/*' => Http::response(fakeGeminiTestOkResponse(), 200),
    ]);

    $component = Livewire::test(AiSettingsComponent::class);

    for ($i = 1; $i <= 5; $i++) {
        $key = 'fake-key-ratelimit-000'.$i;
        $component
            ->set('apiKey', $key)
            ->call('testConnection')
            ->assertOk()
            ->assertSee('Connection succeeded.')
            ->assertSet('apiKey', $key);
    }

    Http::assertSentCount(5);

    // 6th call within the same minute must be rate-limited without sending an outbound request
    $component
        ->set('apiKey', 'fake-key-ratelimit-0006')
        ->call('testConnection')
        ->assertOk()
        ->assertDontSee('Connection succeeded.')
        ->assertSee('Too many attempts')
        ->assertSet('apiKey', 'fake-key-ratelimit-0006');

    Http::assertSentCount(5);
});

it('tests the default model when the owner clears a saved custom model', function () {
    $owner = User::factory()->create(['email' => 'owner@example.com', 'email_verified_at' => now()]);
    allowCeUser($owner);
    $this->actingAs($owner);

    app(AiSettings::class)->save(AiProvider::Gemini, 'fake-key-model-0001', null, 'custom-model-1');

    Http::fake([
        'https://generativelanguage.googleapis.com/*' => Http::response(fakeGeminiTestOkResponse(), 200),
    ]);

    Livewire::test(AiSettingsComponent::class)
        ->assertSet('model', 'custom-model-1')
        ->set('model', '')
        ->call('testConnection')
        ->assertSee('Connection succeeded.');

    Http::assertSentCount(1);
    Http::assertSent(fn ($request) => str_contains($request->url(), config('tagging.model'))
        && ! str_contains($request->url(), 'custom-model-1'));
});

it('gives Ollama time to load a model and says so when it still does not answer', function () {
    $owner = User::factory()->create(['email' => 'owner@example.com', 'email_verified_at' => now()]);
    allowCeUser($owner);
    $this->actingAs($owner);

    $timeout = null;
    Http::fake(function (Request $request, array $options) use (&$timeout): never {
        $timeout = $options['timeout'] ?? null;

        throw new ConnectionException('cURL error 28: Operation timed out after 55001 milliseconds with 0 bytes received');
    });

    Livewire::test(AiSettingsComponent::class)
        ->set('provider', 'ollama')
        ->set('url', 'http://ollama.local:11434')
        ->set('model', 'qwen3:8b')
        ->call('testConnection')
        ->assertOk()
        ->assertSee('Ollama did not answer in time. The model may still be loading; try again.')
        ->assertDontSee('Could not reach Ollama.');

    expect($timeout)->toBeGreaterThan(30)
        ->and($timeout)->toBeLessThan((new \App\Jobs\ClassifySourceJob(1, 1))->timeout);
});
