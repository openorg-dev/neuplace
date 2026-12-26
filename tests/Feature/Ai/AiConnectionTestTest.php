<?php

declare(strict_types=1);

use App\Enums\AiProvider;
use App\Jobs\ClassifySourceJob;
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

it('refuses testConnection on an unconfigured provider before sending any request', function () {
    $owner = User::factory()->create(['email' => 'owner@example.com', 'email_verified_at' => now()]);
    allowCeUser($owner);
    $this->actingAs($owner);

    Livewire::test(AiSettingsComponent::class)
        ->call('testConnection', 'gemini')
        ->assertOk();

    Livewire::test(AiSettingsComponent::class)
        ->call('testConnection', 'ollama')
        ->assertOk();

    Http::assertNothingSent();
    expect(AiSetting::count())->toBe(0);
});

it('tests the connection with the typed key on connect without logging it or putting it in the snapshot', function () {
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

    $component = Livewire::test(AiSettingsComponent::class)
        ->call('connect', 'gemini', $typedKey, null, null)
        ->assertHasNoErrors()
        ->assertDontSee($typedKey);

    expect(json_encode($component->snapshot))->not->toContain($typedKey);

    Http::assertSentCount(1);
    Http::assertSent(function (Request $request) use ($typedKey): bool {
        return $request->header('x-goog-api-key') === [$typedKey]
            && str_contains($request->url(), 'models/gemini-2.5-flash-lite:generateContent');
    });

    expect(AiSetting::where('provider', 'gemini')->exists())->toBeTrue();

    foreach ($logged as $entry) {
        expect($entry)->not->toContain($typedKey);
    }
});

it('tests Ollama connection with the real classification request shape on connect', function () {
    $owner = User::factory()->create(['email' => 'owner@example.com', 'email_verified_at' => now()]);
    allowCeUser($owner);
    $this->actingAs($owner);

    Http::fake([
        'http://ollama.local:11434/*' => Http::response(fakeOllamaTestOkResponse(), 200),
    ]);

    Livewire::test(AiSettingsComponent::class)
        ->call('connect', 'ollama', null, 'http://ollama.local:11434', 'llama3.2:3b')
        ->assertHasNoErrors();

    expect(AiSetting::where('provider', 'ollama')->exists())->toBeTrue();
    Http::assertSentCount(1);

    Http::assertSent(fn (Request $r): bool => $r->url() === 'http://ollama.local:11434/api/chat'
        && ! $r->hasHeader('Authorization')
        && data_get($r->data(), 'options.temperature') == 0
        && ($r->data()['model'] ?? null) === 'llama3.2:3b');
});

it('tests the connection with the effective stored key and shows the result in the row', function () {
    $owner = User::factory()->create(['email' => 'owner@example.com', 'email_verified_at' => now()]);
    allowCeUser($owner);
    $this->actingAs($owner);

    $storedKey = 'fake-key-stored-5678';
    app(AiSettings::class)->save(AiProvider::Gemini, $storedKey, null, 'gemini-2.5-flash');

    Http::fake([
        'https://generativelanguage.googleapis.com/*' => Http::response(fakeGeminiTestOkResponse(), 200),
    ]);

    $component = Livewire::test(AiSettingsComponent::class)
        ->call('testConnection', 'gemini')
        ->assertHasNoErrors()
        ->assertSee('Connection succeeded.')
        ->assertDontSee($storedKey);

    expect($component->get('results.gemini'))->toBe([
        'ok' => true,
        'message' => 'Connection succeeded.',
    ]);
    expect(json_encode($component->snapshot))->not->toContain($storedKey);

    Http::assertSentCount(1);
    Http::assertSent(function (Request $request) use ($storedKey): bool {
        return $request->header('x-goog-api-key') === [$storedKey]
            && str_contains($request->url(), 'models/gemini-2.5-flash:generateContent');
    });
});

it('handles a rejected key with a fixed message without storing it, leaking the raw provider response, or logging the key', function () {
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

    $component = Livewire::test(AiSettingsComponent::class)
        ->call('connect', 'gemini', $badKey, null, null)
        ->assertOk()
        ->assertHasErrors(['apiKey'])
        ->assertSee('API key was rejected.')
        ->assertDontSee($rawLeak)
        ->assertDontSee($badKey);

    expect(json_encode($component->snapshot))->not->toContain($badKey)
        ->and(AiSetting::where('provider', 'gemini')->exists())->toBeFalse();

    Http::assertSentCount(1);

    foreach ($logged as $entry) {
        expect($entry)->not->toContain($badKey);
    }
});

it('maps HTTP 400 to provider rejection and 401 or Gemini invalid-key 400 to API key rejection', function (string $provider, string $urlPattern, int $status, array $body, string $expectedMessage, string $expectedErrorKey) {
    $owner = User::factory()->create(['email' => 'owner@example.com', 'email_verified_at' => now()]);
    allowCeUser($owner);
    $this->actingAs($owner);

    Http::fake([
        $urlPattern => Http::response($body, $status),
    ]);

    $component = Livewire::test(AiSettingsComponent::class);

    if ($provider === 'ollama') {
        $component->call('connect', 'ollama', null, 'http://ollama.local:11434', 'llama3.2:3b');
    } else {
        $component->call('connect', 'gemini', 'fake-key-err-1234', null, null);
    }

    $component
        ->assertOk()
        ->assertHasErrors([$expectedErrorKey])
        ->assertSee($expectedMessage)
        ->assertDontSee('RAW_UPSTREAM_DETAIL');

    expect(AiSetting::count())->toBe(0);
})->with([
    'ollama 400' => [
        'ollama',
        'http://ollama.local:11434/*',
        400,
        ['error' => 'RAW_UPSTREAM_DETAIL bad request'],
        'The provider rejected the request.',
        'connection',
    ],
    'gemini 401' => [
        'gemini',
        'https://generativelanguage.googleapis.com/*',
        401,
        ['error' => ['code' => 401, 'message' => 'RAW_UPSTREAM_DETAIL unauthorized', 'status' => 'UNAUTHENTICATED']],
        'API key was rejected.',
        'apiKey',
    ],
    'gemini 400 for another reason' => [
        'gemini',
        'https://generativelanguage.googleapis.com/*',
        400,
        ['error' => ['code' => 400, 'message' => 'RAW_UPSTREAM_DETAIL', 'status' => 'FAILED_PRECONDITION']],
        'The provider rejected the request.',
        'connection',
    ],
    'gemini 400 invalid api key' => [
        'gemini',
        'https://generativelanguage.googleapis.com/*',
        400,
        ['error' => ['code' => 400, 'message' => 'API key not valid. RAW_UPSTREAM_DETAIL', 'status' => 'INVALID_ARGUMENT', 'details' => [['reason' => 'API_KEY_INVALID']]]],
        'API key was rejected.',
        'apiKey',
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

    $component = Livewire::test(AiSettingsComponent::class);

    if ($provider === 'ollama') {
        $component->call('connect', 'ollama', null, 'http://ollama.local:11434', 'llama3.2:3b')
            ->assertHasErrors(['url']);
    } else {
        $component->call('connect', 'gemini', $typedKey, null, null)
            ->assertHasErrors(['connection'])
            ->assertDontSee($typedKey);

        expect(json_encode($component->snapshot))->not->toContain($typedKey);
    }

    $component
        ->assertOk()
        ->assertSee($expectedMessage)
        ->assertDontSee($rawExceptionDetail);

    expect(AiSetting::count())->toBe(0);

    foreach ($logged as $entry) {
        expect($entry)->not->toContain($typedKey);
    }
})->with([
    'gemini' => ['gemini', 'https://generativelanguage.googleapis.com/*', 'Could not reach Google Gemini.'],
    'ollama' => ['ollama', 'http://ollama.local:11434/*', 'Could not reach Ollama.'],
]);

it('reports a wrong address when Ollama responds with a redirect that causes a TypeError', function () {
    $owner = User::factory()->create(['email' => 'owner@example.com', 'email_verified_at' => now()]);
    allowCeUser($owner);
    $this->actingAs($owner);

    Http::fake([
        'http://ollama.local:11434/*' => Http::response('', 302, ['Location' => 'https://other.example.com/api/chat']),
    ]);

    Livewire::test(AiSettingsComponent::class)
        ->call('connect', 'ollama', null, 'http://ollama.local:11434', 'llama3.2:3b')
        ->assertOk()
        ->assertHasErrors(['url'])
        ->assertSee('Wrong Ollama address.');

    expect(AiSetting::count())->toBe(0);
});

it('fails the connection test when the model returns values outside the closed vocabulary', function () {
    $owner = User::factory()->create(['email' => 'owner@example.com', 'email_verified_at' => now()]);
    allowCeUser($owner);
    $this->actingAs($owner);

    Http::fake([
        'http://ollama.local:11434/*' => Http::response(fakeOllamaTestOkResponse('unknown', 'unknown'), 200),
    ]);

    Livewire::test(AiSettingsComponent::class)
        ->call('connect', 'ollama', null, 'http://ollama.local:11434', 'llama3.2:3b')
        ->assertOk()
        ->assertHasErrors(['connection']);

    expect(AiSetting::count())->toBe(0);
});

it('handles model not found and provider quota responses with fixed messages without leaking raw provider details', function (int $status, string $rawLeak, string $expectedMessage, string $expectedErrorKey) {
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

    $component = Livewire::test(AiSettingsComponent::class)
        ->call('connect', 'gemini', $typedKey, null, null)
        ->assertOk()
        ->assertHasErrors([$expectedErrorKey])
        ->assertSee($expectedMessage)
        ->assertDontSee($rawLeak)
        ->assertDontSee($typedKey);

    expect(json_encode($component->snapshot))->not->toContain($typedKey)
        ->and(AiSetting::count())->toBe(0);

    Http::assertSentCount(1);
})->with([
    'model not found' => [404, 'RAW_MODEL_NOT_FOUND_UPSTREAM_DETAIL', 'Model was not found.', 'model'],
    'quota exceeded' => [429, 'RAW_QUOTA_EXCEEDED_UPSTREAM_DETAIL', 'Quota or rate limit exceeded.', 'connection'],
]);

it('rate limits testConnection to 5 attempts per minute and sends no further HTTP requests', function () {
    $owner = User::factory()->create(['email' => 'owner@example.com', 'email_verified_at' => now()]);
    allowCeUser($owner);
    $this->actingAs($owner);

    app(AiSettings::class)->save(AiProvider::Gemini, 'fake-key-ratelimit-0001', null, 'gemini-2.5-flash-lite');

    Http::fake([
        'https://generativelanguage.googleapis.com/*' => Http::response(fakeGeminiTestOkResponse(), 200),
    ]);

    $component = Livewire::test(AiSettingsComponent::class);

    for ($i = 1; $i <= 5; $i++) {
        $component
            ->call('testConnection', 'gemini')
            ->assertOk()
            ->assertSee('Connection succeeded.');

        expect($component->get('results.gemini.ok'))->toBeTrue();
    }

    Http::assertSentCount(5);

    // 6th call within the same minute must be rate-limited without sending an outbound request
    $component
        ->call('testConnection', 'gemini')
        ->assertOk()
        ->assertDontSee('Connection succeeded.');

    expect($component->get('results.gemini.ok'))->toBeFalse()
        ->and($component->get('results.gemini.message'))->toMatch('/too many/i');

    Http::assertSentCount(5);
});

it('tests the default model when the owner clears a saved custom model on edit', function () {
    $owner = User::factory()->create(['email' => 'owner@example.com', 'email_verified_at' => now()]);
    allowCeUser($owner);
    $this->actingAs($owner);

    app(AiSettings::class)->save(AiProvider::Gemini, 'fake-key-model-0001', null, 'custom-model-1');

    Http::fake([
        'https://generativelanguage.googleapis.com/*' => Http::response(fakeGeminiTestOkResponse(), 200),
    ]);

    Livewire::test(AiSettingsComponent::class)
        ->call('updateConnection', 'gemini', '', null, '')
        ->assertHasNoErrors();

    Http::assertSentCount(1);
    Http::assertSent(fn ($request) => str_contains($request->url(), config('tagging.model'))
        && ! str_contains($request->url(), 'custom-model-1'));
    expect(app(AiSettings::class)->resolve(AiProvider::Gemini)->model)->toBe(config('tagging.model'));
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
        ->call('connect', 'ollama', null, 'http://ollama.local:11434', 'qwen3:8b')
        ->assertOk()
        ->assertHasErrors(['connection'])
        ->assertSee('Ollama did not answer in time. The model may still be loading; try again.')
        ->assertDontSee('Could not reach Ollama.');

    expect(AiSetting::count())->toBe(0)
        ->and($timeout)->toBeGreaterThan(30)
        ->and($timeout)->toBeLessThan((new ClassifySourceJob(1, 1))->timeout);
});
