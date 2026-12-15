<?php

declare(strict_types=1);

use App\Enums\AiConnectionProblem;
use App\Enums\AiConnectionStatus;
use App\Enums\AiProvider;
use App\Livewire\Settings\AiSettings as AiSettingsComponent;
use App\Models\AiSetting;
use App\Models\User;
use App\Services\Ai\AiConnectionHealth;
use App\Services\Ai\AiSettings;
use App\Services\Ai\OllamaModels;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Livewire\Livewire;

uses(RefreshDatabase::class);

function ollamaModelListTagsResponse(array $models): array
{
    return [
        'models' => array_map(
            fn (mixed $item): mixed => is_string($item) ? ['name' => $item, 'size' => 1024] : $item,
            $models,
        ),
    ];
}

function ollamaModelListChatOk(string $model = 'llama3.2:3b'): array
{
    return [
        'model' => $model,
        'message' => [
            'role' => 'assistant',
            'content' => json_encode(['topic' => 'design', 'purpose' => 'publication'], JSON_THROW_ON_ERROR),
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
        'services.source_classifier' => 'gemini',
    ]);
});

// -----------------------------------------------------------------------------
// Service: App\Services\Ai\OllamaModels
// -----------------------------------------------------------------------------

it('fetches installed models from /api/tags with strict timeouts and no redirects', function () {
    $capturedOptions = null;

    Http::fake([
        'http://ollama.local:11434/api/tags' => function (Request $request, array $options) use (&$capturedOptions) {
            $capturedOptions = $options;

            return Http::response(ollamaModelListTagsResponse(['qwen2.5:7b', 'llama3.2:3b']), 200);
        },
    ]);

    $result = app(OllamaModels::class)->list('http://ollama.local:11434///');

    expect($result)->toBe([
        'models' => ['qwen2.5:7b', 'llama3.2:3b'],
        'problem' => null,
    ])
        ->and($capturedOptions)->toBeArray()
        ->and($capturedOptions['allow_redirects'] ?? null)->toBeFalse()
        ->and($capturedOptions['connect_timeout'] ?? null)->toBe(3)
        ->and($capturedOptions['timeout'] ?? null)->toBe(5);

    Http::assertSentCount(1);
    Http::assertSent(fn (Request $request): bool => $request->method() === 'GET'
        && $request->url() === 'http://ollama.local:11434/api/tags');
});

it('treats an empty models array as a valid response with no problem', function () {
    Http::fake([
        'http://ollama.local:11434/api/tags' => Http::response(['models' => []], 200),
    ]);

    $result = app(OllamaModels::class)->list('http://ollama.local:11434');

    expect($result)->toBe([
        'models' => [],
        'problem' => null,
    ]);
});

it('filters invalid model names, deduplicates in received order, and enforces length and count limits', function () {
    $maxLenName = str_repeat('a', 200);
    $tooLongName = str_repeat('b', 201);

    Http::fake([
        'http://ollama.local:11434/api/tags' => Http::response([
            'models' => [
                ['name' => 'z-model:1.0'],
                ['name' => 'hf.co/org/Llama-3.2_3B:Q4_K_M'],
                ['name' => $maxLenName],
                ['name' => $tooLongName],
                ['name' => 'z-model:1.0'],
                ['name' => ''],
                ['name' => 'has space:3b'],
                ['name' => "newline\nmodel"],
                ['name' => 'bad?query=1'],
                ['name' => 'bad<script>'],
                ['name' => 12345],
                ['name' => null],
                ['name' => ['nested']],
                ['size' => 1024],
                'plain-string-entry',
                null,
                ['name' => 'a-model:latest'],
                ['name' => 'hf.co/org/Llama-3.2_3B:Q4_K_M'],
            ],
        ], 200),
    ]);

    $result = app(OllamaModels::class)->list('http://ollama.local:11434');

    expect($result['problem'])->toBeNull()
        ->and($result['models'])->toBe([
            'z-model:1.0',
            'hf.co/org/Llama-3.2_3B:Q4_K_M',
            $maxLenName,
            'a-model:latest',
        ])
        ->and(array_is_list($result['models']))->toBeTrue();
});

it('caps the returned model list at 200 entries in received order', function () {
    $names = array_map(
        fn (int $i): string => sprintf('model-%03d:latest', $i),
        range(1, 250),
    );

    Http::fake([
        'http://ollama.local:11434/api/tags' => Http::response(ollamaModelListTagsResponse($names), 200),
    ]);

    $result = app(OllamaModels::class)->list('http://ollama.local:11434');

    expect($result['problem'])->toBeNull()
        ->and($result['models'])->toHaveCount(200)
        ->and($result['models'][0])->toBe('model-001:latest')
        ->and($result['models'][199])->toBe('model-200:latest');
});

it('maps ConnectionException to Unreachable without retrying', function () {
    $attempts = 0;

    Http::fake([
        'http://ollama.local:11434/api/tags' => function () use (&$attempts) {
            $attempts++;
            throw new ConnectionException('Connection refused');
        },
    ]);

    $result = app(OllamaModels::class)->list('http://ollama.local:11434');

    expect($result)->toBe([
        'models' => [],
        'problem' => AiConnectionProblem::Unreachable,
    ])
        ->and($attempts)->toBe(1);
});

it('maps 404 to WrongAddress without retrying', function () {
    Http::fake([
        'http://ollama.local:11434/api/tags' => Http::response('Not found', 404),
    ]);

    $result = app(OllamaModels::class)->list('http://ollama.local:11434');

    expect($result)->toBe([
        'models' => [],
        'problem' => AiConnectionProblem::WrongAddress,
    ]);

    Http::assertSentCount(1);
});

it('maps other non-2xx statuses to ProviderError without retrying', function (int $status) {
    Http::fake([
        'http://ollama.local:11434/api/tags' => Http::response(['error' => 'upstream failure'], $status),
    ]);

    $result = app(OllamaModels::class)->list('http://ollama.local:11434');

    expect($result)->toBe([
        'models' => [],
        'problem' => AiConnectionProblem::ProviderError,
    ]);

    Http::assertSentCount(1);
})->with([
    '401 unauthorized' => [401],
    '403 forbidden' => [403],
    '500 internal server error' => [500],
    '502 bad gateway' => [502],
    '503 service unavailable' => [503],
]);

it('maps 2xx responses without a models array to WrongAddress', function (mixed $body) {
    Http::fake([
        'http://ollama.local:11434/api/tags' => Http::response($body, 200),
    ]);

    $result = app(OllamaModels::class)->list('http://ollama.local:11434');

    expect($result)->toBe([
        'models' => [],
        'problem' => AiConnectionProblem::WrongAddress,
    ]);
})->with([
    'missing models key' => [['status' => 'ok']],
    'models is a string' => [['models' => 'llama3.2:3b']],
    'models is null' => [['models' => null]],
    'html body' => ['<html><body>Welcome</body></html>'],
    'empty body' => [''],
]);

it('does not follow redirects and maps a 3xx without a models array to WrongAddress', function (int $status) {
    $capturedOptions = null;

    Http::fake([
        'http://ollama.local:11434/api/tags' => function (Request $request, array $options) use (&$capturedOptions, $status) {
            $capturedOptions = $options;

            return Http::response('', $status, ['Location' => 'http://169.254.169.254/latest/meta-data/']);
        },
    ]);

    $result = app(OllamaModels::class)->list('http://ollama.local:11434');

    expect($result)->toBe([
        'models' => [],
        'problem' => AiConnectionProblem::WrongAddress,
    ])
        ->and($capturedOptions['allow_redirects'] ?? null)->toBeFalse();

    Http::assertSentCount(1);
})->with([
    '301 moved permanently' => [301],
    '302 found' => [302],
    '307 temporary redirect' => [307],
]);

it('never logs or returns the upstream response body', function () {
    $sentinel = 'upstream-secret-body-token-98765';
    $logged = [];

    Log::listen(function (MessageLogged $event) use (&$logged): void {
        $logged[] = $event->message.' '.json_encode($event->context);
    });

    Http::fake([
        'http://ollama.local:11434/api/tags' => Http::sequence()
            ->push(['error' => $sentinel], 500)
            ->push("<html>{$sentinel}</html>", 200),
    ]);

    $service = app(OllamaModels::class);
    $first = $service->list('http://ollama.local:11434');
    $second = $service->list('http://ollama.local:11434');

    expect(json_encode($first))->not->toContain($sentinel)
        ->and(json_encode($second))->not->toContain($sentinel)
        ->and(implode("\n", $logged))->not->toContain($sentinel);
});

// -----------------------------------------------------------------------------
// Livewire action: App\Livewire\Settings\AiSettings::listModels
// -----------------------------------------------------------------------------

it('enforces owner-only access on listModels', function () {
    $owner = User::factory()->create(['email' => 'owner@example.com', 'preferences' => []]);
    $member = User::factory()->create(['email' => 'member@example.com', 'preferences' => []]);
    allowCeUser($owner, $member);

    $this->actingAs($owner);
    $page = Livewire::test(AiSettingsComponent::class)->assertOk();

    // Revoke owner role mid-session
    allowCeUser($member, $owner);
    $page->call('listModels', 'http://ollama.local:11434')
        ->assertStatus(403);

    Http::assertNothingSent();
});

it('rejects invalid addresses without sending HTTP or adding to the error bag', function (string $invalidUrl) {
    $owner = User::factory()->create(['email' => 'owner@example.com', 'preferences' => []]);
    allowCeUser($owner);
    $this->actingAs($owner);

    $returned = null;

    Livewire::test(AiSettingsComponent::class)
        ->call('listModels', $invalidUrl)
        ->assertHasNoErrors()
        ->assertReturned(function (mixed $data) use (&$returned): bool {
            $returned = $data;

            return is_array($data);
        });

    expect($returned)->toBeArray()
        ->and($returned['models'] ?? null)->toBe([])
        ->and($returned['message'] ?? null)->toBeString()->not->toBe('');

    Http::assertNothingSent();
})->with([
    'empty string' => [''],
    'whitespace only' => ['   '],
    'not a url' => ['ollama-local'],
    'ftp scheme' => ['ftp://ollama.local:11434'],
    'javascript scheme' => ['javascript:alert(1)'],
]);

it('trims the address before validating and requesting models', function () {
    $owner = User::factory()->create(['email' => 'owner@example.com', 'preferences' => []]);
    allowCeUser($owner);
    $this->actingAs($owner);

    Http::fake([
        'http://ollama.local:11434/api/tags' => Http::response(
            ollamaModelListTagsResponse(['llama3.2:3b', 'qwen2.5:7b']),
            200,
        ),
    ]);

    Livewire::test(AiSettingsComponent::class)
        ->call('listModels', '  http://ollama.local:11434/  ')
        ->assertHasNoErrors()
        ->assertReturned([
            'models' => ['llama3.2:3b', 'qwen2.5:7b'],
            'message' => null,
        ]);

    Http::assertSentCount(1);
});

it('returns the empty-install hint when Ollama has no models installed', function () {
    $owner = User::factory()->create(['email' => 'owner@example.com', 'preferences' => []]);
    allowCeUser($owner);
    $this->actingAs($owner);

    Http::fake([
        'http://ollama.local:11434/api/tags' => Http::response(['models' => []], 200),
    ]);

    Livewire::test(AiSettingsComponent::class)
        ->call('listModels', 'http://ollama.local:11434')
        ->assertHasNoErrors()
        ->assertReturned([
            'models' => [],
            'message' => 'No models are installed. Run "ollama pull llama3.2:3b" on the server, then try again.',
        ]);
});

it('returns the provider problem message without touching the error bag, stored settings, or connection health', function (callable $fakeResponse, AiConnectionProblem $expectedProblem) {
    $owner = User::factory()->create(['email' => 'owner@example.com', 'preferences' => []]);
    allowCeUser($owner);
    $this->actingAs($owner);

    $aiSettings = app(AiSettings::class);
    $health = app(AiConnectionHealth::class);

    // Pre-configure Ollama as Healthy to confirm listModels never alters saved config or health
    $aiSettings->save(AiProvider::Ollama, null, 'http://saved-ollama.local:11434', 'llama3.2:3b');
    $health->record($aiSettings->resolve(AiProvider::Ollama), null);

    Http::fake([
        'http://other-ollama.local:11434/api/tags' => $fakeResponse,
    ]);

    $page = Livewire::test(AiSettingsComponent::class);
    $initialResults = $page->get('results');

    $page->call('listModels', 'http://other-ollama.local:11434')
        ->assertHasNoErrors()
        ->assertReturned([
            'models' => [],
            'message' => $expectedProblem->message(AiProvider::Ollama),
        ]);

    expect($page->get('results'))->toBe($initialResults)
        ->and($health->status(AiProvider::Ollama))->toBe(AiConnectionStatus::Healthy)
        ->and($aiSettings->resolve(AiProvider::Ollama)->url)->toBe('http://saved-ollama.local:11434')
        ->and($aiSettings->resolve(AiProvider::Ollama)->model)->toBe('llama3.2:3b')
        ->and(AiSetting::count())->toBe(1);
})->with([
    'unreachable' => [
        fn () => throw new ConnectionException('refused'),
        AiConnectionProblem::Unreachable,
    ],
    '404 wrong address' => [
        fn () => Http::response('Not Found', 404),
        AiConnectionProblem::WrongAddress,
    ],
    '500 provider error' => [
        fn () => Http::response(['error' => 'boom'], 500),
        AiConnectionProblem::ProviderError,
    ],
    '200 non-ollama body' => [
        fn () => Http::response(['hello' => 'world'], 200),
        AiConnectionProblem::WrongAddress,
    ],
]);

it('stores nothing and leaves health untouched when unconfigured', function () {
    $owner = User::factory()->create(['email' => 'owner@example.com', 'preferences' => []]);
    allowCeUser($owner);
    $this->actingAs($owner);

    Http::fake([
        'http://ollama.local:11434/api/tags' => Http::response(
            ollamaModelListTagsResponse(['llama3.2:3b']),
            200,
        ),
    ]);

    $aiSettings = app(AiSettings::class);
    $health = app(AiConnectionHealth::class);

    Livewire::test(AiSettingsComponent::class)
        ->call('listModels', 'http://ollama.local:11434')
        ->assertHasNoErrors()
        ->assertReturned([
            'models' => ['llama3.2:3b'],
            'message' => null,
        ]);

    expect(AiSetting::count())->toBe(0)
        ->and($aiSettings->isConfigured())->toBeFalse()
        ->and($health->status(AiProvider::Ollama))->toBe(AiConnectionStatus::NotConfigured);
});

it('enforces a 20-per-minute rate limit on listModels separate from the connection test limit', function () {
    $owner = User::factory()->create(['email' => 'owner@example.com', 'preferences' => []]);
    allowCeUser($owner);
    $this->actingAs($owner);

    Http::fake([
        'http://ollama.local:11434/api/tags' => Http::response(
            ollamaModelListTagsResponse(['llama3.2:3b']),
            200,
        ),
        'http://ollama.local:11434/api/chat' => Http::response(ollamaModelListChatOk(), 200),
    ]);

    $page = Livewire::test(AiSettingsComponent::class);

    for ($i = 1; $i <= 20; $i++) {
        $page->call('listModels', 'http://ollama.local:11434')
            ->assertHasNoErrors()
            ->assertReturned([
                'models' => ['llama3.2:3b'],
                'message' => null,
            ]);
    }
    Http::assertSentCount(20);

    // 21st listModels call is rate limited with no HTTP sent and no error bag entry
    $page->call('listModels', 'http://ollama.local:11434')
        ->assertHasNoErrors()
        ->assertReturned([
            'models' => [],
            'message' => 'Too many tries. Try again in a minute.',
        ]);
    Http::assertSentCount(20);

    // Connection test's own 5-per-minute bucket is completely unaffected
    $page->call('connect', 'ollama', null, 'http://ollama.local:11434', 'llama3.2:3b')
        ->assertHasNoErrors();
    for ($i = 1; $i <= 4; $i++) {
        $page->call('testConnection', 'ollama')
            ->assertHasNoErrors()
            ->assertSee('Connection succeeded.');
    }
    Http::assertSentCount(25);

    // After the minute passes, exhaust the 5 connection tests first and verify listModels still works
    $this->travel(2)->minutes();
    for ($i = 1; $i <= 5; $i++) {
        $page->call('testConnection', 'ollama')
            ->assertHasNoErrors()
            ->assertSee('Connection succeeded.');
    }
    Http::assertSentCount(30);

    // 6th connection test is blocked, but listModels is still allowed
    $page->call('testConnection', 'ollama')
        ->assertSet('results.ollama.ok', false);
    Http::assertSentCount(30);

    $page->call('listModels', 'http://ollama.local:11434')
        ->assertHasNoErrors()
        ->assertReturned([
            'models' => ['llama3.2:3b'],
            'message' => null,
        ]);
    Http::assertSentCount(31);
});

// -----------------------------------------------------------------------------
// Journeys
// -----------------------------------------------------------------------------

it('journey: lists installed models and connects using a listed model', function () {
    $owner = User::factory()->create(['email' => 'owner@example.com', 'preferences' => []]);
    allowCeUser($owner);
    $this->actingAs($owner);

    Http::fake([
        'http://ollama.local:11434/api/tags' => Http::response(
            ollamaModelListTagsResponse(['llama3.2:3b', 'qwen2.5:7b']),
            200,
        ),
        'http://ollama.local:11434/api/chat' => Http::response(
            ollamaModelListChatOk('qwen2.5:7b'),
            200,
        ),
    ]);

    $aiSettings = app(AiSettings::class);
    $health = app(AiConnectionHealth::class);
    $listed = null;

    $page = Livewire::test(AiSettingsComponent::class)
        ->call('listModels', 'http://ollama.local:11434')
        ->assertHasNoErrors()
        ->assertReturned(function (mixed $data) use (&$listed): bool {
            $listed = $data;

            return $data === [
                'models' => ['llama3.2:3b', 'qwen2.5:7b'],
                'message' => null,
            ];
        });

    expect(AiSetting::count())->toBe(0);

    $chosenModel = $listed['models'][1];

    $page->call('connect', 'ollama', null, 'http://ollama.local:11434', $chosenModel)
        ->assertHasNoErrors()
        ->assertDispatched('ai-settings-updated')
        ->assertSee('In use')
        ->assertSee('qwen2.5:7b');

    expect($aiSettings->activeProvider())->toBe(AiProvider::Ollama)
        ->and($aiSettings->resolve(AiProvider::Ollama)->url)->toBe('http://ollama.local:11434')
        ->and($aiSettings->resolve(AiProvider::Ollama)->model)->toBe('qwen2.5:7b')
        ->and($health->status(AiProvider::Ollama))->toBe(AiConnectionStatus::Healthy);
});

it('journey: falls back to connecting with a typed model when listing fails', function () {
    $owner = User::factory()->create(['email' => 'owner@example.com', 'preferences' => []]);
    allowCeUser($owner);
    $this->actingAs($owner);

    Http::fake([
        'http://ollama.local:11434/api/tags' => Http::response('Not Found', 404),
        'http://ollama.local:11434/api/chat' => Http::response(
            ollamaModelListChatOk('llama3.2:3b'),
            200,
        ),
    ]);

    $aiSettings = app(AiSettings::class);
    $health = app(AiConnectionHealth::class);

    $page = Livewire::test(AiSettingsComponent::class)
        ->call('listModels', 'http://ollama.local:11434')
        ->assertHasNoErrors()
        ->assertReturned([
            'models' => [],
            'message' => AiConnectionProblem::WrongAddress->message(AiProvider::Ollama),
        ]);

    expect(AiSetting::count())->toBe(0)
        ->and($health->status(AiProvider::Ollama))->toBe(AiConnectionStatus::NotConfigured);

    // Listing failure never blocks connecting with a typed model
    $page->call('connect', 'ollama', null, 'http://ollama.local:11434', 'llama3.2:3b')
        ->assertHasNoErrors()
        ->assertDispatched('ai-settings-updated')
        ->assertSee('In use')
        ->assertSee('llama3.2:3b');

    expect($aiSettings->activeProvider())->toBe(AiProvider::Ollama)
        ->and($aiSettings->resolve(AiProvider::Ollama)->url)->toBe('http://ollama.local:11434')
        ->and($aiSettings->resolve(AiProvider::Ollama)->model)->toBe('llama3.2:3b')
        ->and($health->status(AiProvider::Ollama))->toBe(AiConnectionStatus::Healthy);
});

it('points Docker users to the right address when localhost cannot be reached', function (string $url, bool $hint) {
    $owner = User::factory()->create(['email' => 'owner@example.com', 'preferences' => []]);
    allowCeUser($owner);
    $this->actingAs($owner);
    Http::preventStrayRequests();
    Http::fake(fn () => throw new ConnectionException('refused'));

    $advice = 'If Neuplace runs in Docker, use http://host.docker.internal:11434.';

    $page = Livewire::test(AiSettingsComponent::class)
        ->assertSee('http://host.docker.internal:11434')
        ->assertDontSee('llama3.2:3b');
    $listed = $page->call('listModels', $url)->effects['returns'][0]['message'];
    $page->call('connect', 'ollama', null, $url, 'llama3.2:3b')->assertHasErrors('url');

    expect($listed)->toContain('Could not reach Ollama.')
        ->and(str_contains($listed, $advice))->toBe($hint)
        ->and(str_contains($page->errors()->first('url'), $advice))->toBe($hint);
})->with([
    'localhost' => ['http://localhost:11434', true],
    '127.0.0.1' => ['http://127.0.0.1:11434', true],
    'another host' => ['http://ollama.local:11434', false],
]);

it('shows in the row why connecting failed, because the window is already closed', function () {
    $owner = User::factory()->create(['email' => 'owner@example.com', 'preferences' => []]);
    allowCeUser($owner);
    $this->actingAs($owner);
    Http::preventStrayRequests();
    Http::fake(fn () => throw new ConnectionException('refused'));

    $page = Livewire::test(AiSettingsComponent::class)
        ->call('connect', 'ollama', null, 'nonsense', 'qwen3:8b')
        ->assertHasErrors('url')
        ->assertSet('results.ollama', ['ok' => false, 'message' => 'Enter a valid http or https address.'])
        ->call('connect', 'ollama', null, 'http://ollama.local:11434', 'qwen3:8b')
        ->assertSet('results.ollama', ['ok' => false, 'message' => 'Could not reach Ollama.']);

    // Cancelling the window that opened again clears the row as well.
    $page->call('resetModalErrors', 'ollama')->assertHasNoErrors();
    expect($page->get('results'))->not->toHaveKey('ollama');

    // Gemini's window stays open and shows the reason itself.
    $page->call('connect', 'gemini', 'fake-good-key-1111')->assertHasErrors();
    expect($page->get('results'))->not->toHaveKey('gemini')
        ->and(AiSetting::count())->toBe(0);
});
