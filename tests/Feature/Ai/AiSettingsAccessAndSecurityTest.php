<?php

declare(strict_types=1);

use App\Enums\AiProvider;
use App\Livewire\Settings\AiSettings as AiSettingsComponent;
use App\Livewire\Settings\SourceSettings;
use App\Models\AiSetting;
use App\Models\User;
use App\Services\Ai\AiSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    Http::preventStrayRequests();
});

function initialSettingsSectionFromHtml(string $html): string
{
    preg_match('/active: \'([a-z-]+)\'/', $html, $match);

    return $match[1] ?? '';
}

it('opens /settings/ai directly and after a refresh for the owner, and shows Profile to non-owners', function () {
    $js = file_get_contents(resource_path('js/app.js'));
    expect($js)->toContain("'ai'")->toContain('VALID_SETTINGS_SECTIONS');

    $owner = User::factory()->create(['email' => 'owner@example.com', 'email_verified_at' => now()]);
    $member = User::factory()->create(['email' => 'member@example.com', 'email_verified_at' => now()]);
    allowCeUser($owner, $member);

    // AI lives on the System page: the owner sees System, and old AI links open it
    $this->actingAs($owner);

    $ownerGroups = require resource_path('views/settings/partials/_nav-groups.php');
    $ownerSectionIds = collect($ownerGroups)->pluck('items')->flatten(1)->pluck('id')->all();
    expect($ownerSectionIds)->toContain('system')->not->toContain('ai');

    $this->get('/settings/ai')->assertOk();

    $ownerViewerHtml = $this->get(route('settings.viewer', ['page' => 'ai']))->assertOk()->getContent();
    expect(initialSettingsSectionFromHtml($ownerViewerHtml))->toBe('system')
        ->and($ownerViewerHtml)->toContain('id="system"')
        ->and($ownerViewerHtml)->toContain('Test connection');

    // Refreshing keeps the owner on the System section
    $refreshedHtml = $this->get(route('settings.viewer', ['page' => 'system']))->assertOk()->getContent();
    expect(initialSettingsSectionFromHtml($refreshedHtml))->toBe('system');

    // Non-owner does not see the AI nav item or section, and /settings/ai falls back to Profile
    $this->actingAs($member);

    $memberGroups = require resource_path('views/settings/partials/_nav-groups.php');
    $memberSectionIds = collect($memberGroups)->pluck('items')->flatten(1)->pluck('id')->all();
    expect($memberSectionIds)->not->toContain('ai');

    $this->get('/settings/ai')->assertOk();

    $memberViewerHtml = $this->get(route('settings.viewer', ['page' => 'ai']))->assertOk()->getContent();
    expect(initialSettingsSectionFromHtml($memberViewerHtml))->toBe('profile')
        ->and($memberViewerHtml)->not->toContain('id="ai"');
});

it('denies non-owners with 403 on mount and on every AiSettings action', function () {
    $owner = User::factory()->create(['email' => 'owner@example.com', 'email_verified_at' => now()]);
    $member = User::factory()->create(['email' => 'member@example.com', 'email_verified_at' => now()]);
    allowCeUser($owner, $member);

    // Non-owner cannot mount the component
    $this->actingAs($member);
    Livewire::test(AiSettingsComponent::class)->assertStatus(403);

    // If owner privileges are revoked after mount, every action still responds 403
    $this->actingAs($owner);

    $actions = [
        ['connect', ['gemini', 'fake-key-settings-7777', null, null]],
        ['updateConnection', ['gemini', 'fake-key-settings-7777', null, null]],
        ['useProvider', ['gemini']],
        ['testConnection', ['gemini']],
        ['disconnect', ['gemini']],
    ];

    foreach ($actions as [$action, $args]) {
        allowCeUser($owner, $member);
        $component = Livewire::test(AiSettingsComponent::class)->assertOk();

        allowCeUser($member, $owner);
        $component->call($action, ...$args)->assertStatus(403);
    }

    expect(AiSetting::count())->toBe(0);
    Http::assertNothingSent();
});

it('never exposes a typed or stored key in HTML, Livewire snapshot, model serialization, or plaintext database storage', function (string $providerValue, string $providerLabel, string $secretKey, string $lastFour) {
    config(['prism.providers.gemini.api_key' => '']);

    $accept = false;
    Http::fake([
        'https://generativelanguage.googleapis.com/*' => function () use (&$accept, $secretKey) {
            return $accept
                ? Http::response([
                    'candidates' => [
                        [
                            'content' => [
                                'parts' => [
                                    ['text' => json_encode(['topic' => 'design', 'purpose' => 'publication'], JSON_THROW_ON_ERROR)],
                                ],
                            ],
                            'finishReason' => 'STOP',
                        ],
                    ],
                    'modelVersion' => 'gemini-test',
                    'usageMetadata' => ['promptTokenCount' => 10, 'candidatesTokenCount' => 5],
                ], 200)
                : Http::response(['error' => ['code' => 403, 'message' => 'Rejected '.$secretKey, 'status' => 'PERMISSION_DENIED']], 403);
        },
    ]);

    $owner = User::factory()->create(['email' => 'owner@example.com', 'email_verified_at' => now()]);
    allowCeUser($owner);
    $this->actingAs($owner);

    // Even after a failed connect test, the typed key must never appear in HTML or Livewire snapshot
    $failedComponent = Livewire::test(AiSettingsComponent::class)
        ->call('connect', $providerValue, $secretKey, null, null)
        ->assertHasErrors(['apiKey'])
        ->assertDontSee($secretKey);

    expect(json_encode($failedComponent->snapshot))->not->toContain($secretKey);

    // After a successful connect, the key is absent from HTML and Livewire snapshot
    $accept = true;
    $component = Livewire::test(AiSettingsComponent::class)
        ->call('connect', $providerValue, $secretKey, null, null)
        ->assertHasNoErrors()
        ->assertDontSee($secretKey);

    expect(json_encode($component->snapshot))->not->toContain($secretKey);

    // Database column is encrypted, not plaintext
    $rawColumn = DB::table('ai_settings')->where('provider', $providerValue)->value('api_key');
    expect($rawColumn)->not->toBeNull()
        ->and($rawColumn)->not->toBe($secretKey)
        ->and($rawColumn)->not->toContain($secretKey);

    // Model decrypts on read, and hides api_key on array/JSON serialization
    $record = AiSetting::where('provider', $providerValue)->firstOrFail();
    expect($record->api_key)->toBe($secretKey)
        ->and($record->toArray())->not->toHaveKey('api_key')
        ->and($record->toJson())->not->toContain($secretKey);

    // Rendered page and Livewire snapshot show only last four characters (in Edit), never the full key
    $freshComponent = Livewire::test(AiSettingsComponent::class)
        ->assertOk()
        ->assertSee($providerLabel)
        ->assertSee($lastFour)
        ->assertDontSee($secretKey);

    expect(json_encode($freshComponent->snapshot))->not->toContain($secretKey);

    // Disconnecting the key never leaks it into HTML or snapshot
    $freshComponent
        ->call('disconnect', $providerValue)
        ->assertHasNoErrors()
        ->assertDontSee($secretKey);
    expect(json_encode($freshComponent->snapshot))->not->toContain($secretKey);

    $viewerHtml = $this->get(route('settings.viewer', ['page' => 'ai']))->assertOk()->getContent();
    expect($viewerHtml)->not->toContain($secretKey);
})->with([
    'gemini' => ['gemini', 'Google Gemini', 'fake-key-gemini-8492', '8492'],
]);

it('rejects unknown provider values with a validation error instead of an exception', function (string $badProvider) {
    $owner = User::factory()->create(['email' => 'owner@example.com', 'email_verified_at' => now()]);
    allowCeUser($owner);
    $this->actingAs($owner);

    Livewire::test(AiSettingsComponent::class)
        ->call('connect', $badProvider, 'fake-key-1234', null, null)
        ->assertHasErrors();

    Livewire::test(AiSettingsComponent::class)
        ->call('updateConnection', $badProvider, 'fake-key-1234', null, null)
        ->assertHasErrors();

    Livewire::test(AiSettingsComponent::class)
        ->call('useProvider', $badProvider)
        ->assertHasErrors();

    Livewire::test(AiSettingsComponent::class)
        ->call('testConnection', $badProvider)
        ->assertHasErrors();

    Livewire::test(AiSettingsComponent::class)
        ->call('disconnect', $badProvider)
        ->assertHasErrors();

    expect(AiSetting::count())->toBe(0);
    Http::assertNothingSent();
})->with([
    'unknown name' => ['openrouter'],
    'removed openai' => ['openai'],
    'removed anthropic' => ['anthropic'],
    'empty' => [''],
    'traversal' => ['../gemini'],
]);

it('refuses invalid model names with path characters, query characters, spaces, or excessive length on connect and edit', function (string $badModel) {
    config(['prism.providers.gemini.api_key' => '']);

    $owner = User::factory()->create(['email' => 'owner@example.com', 'email_verified_at' => now()]);
    allowCeUser($owner);
    $this->actingAs($owner);

    Livewire::test(AiSettingsComponent::class)
        ->call('connect', 'gemini', 'fake-key-settings-1234', null, $badModel)
        ->assertHasErrors(['model']);

    expect(AiSetting::where('provider', 'gemini')->exists())->toBeFalse();

    app(AiSettings::class)->save(AiProvider::Gemini, 'fake-key-settings-1234', null, 'gemini-2.5-flash');

    Livewire::test(AiSettingsComponent::class)
        ->call('updateConnection', 'gemini', '', null, $badModel)
        ->assertHasErrors(['model']);

    expect(app(AiSettings::class)->resolve(AiProvider::Gemini)->model)->toBe('gemini-2.5-flash');
    Http::assertNothingSent();
})->with([
    'slash' => ['gemini-2.5-flash/extra'],
    'query' => ['gemini-2.5-flash?key=1'],
    'space' => ['gemini 2.5 flash'],
    'hash' => ['gemini-2.5-flash#frag'],
    'too long' => [str_repeat('a', 101)],
]);

it('validates Ollama addresses and rejects non-HTTP schemes and URLs with user info on connect and edit', function (string $badUrl) {
    $owner = User::factory()->create(['email' => 'owner@example.com', 'email_verified_at' => now()]);
    allowCeUser($owner);
    $this->actingAs($owner);

    Livewire::test(AiSettingsComponent::class)
        ->call('connect', AiProvider::Ollama->value, null, $badUrl, 'llama3.2:3b')
        ->assertHasErrors(['url']);

    expect(AiSetting::where('provider', 'ollama')->exists())->toBeFalse();

    app(AiSettings::class)->save(AiProvider::Ollama, null, 'http://ollama.local:11434', 'llama3.2:3b');

    Livewire::test(AiSettingsComponent::class)
        ->call('updateConnection', AiProvider::Ollama->value, null, $badUrl, 'llama3.2:3b')
        ->assertHasErrors(['url']);

    expect(app(AiSettings::class)->resolve(AiProvider::Ollama)->url)->toBe('http://ollama.local:11434');
    Http::assertNothingSent();
})->with([
    'empty' => [''],
    'file scheme' => ['file:///etc/passwd'],
    'ftp scheme' => ['ftp://ollama.local:11434'],
    'javascript scheme' => ['javascript:alert(1)'],
    'user and password' => ['http://user:pass@ollama.local:11434'],
    'user only' => ['https://user@ollama.local:11434'],
    'not a url' => ['ollama.local:11434'],
]);

it('accepts valid Ollama model names including colons and slashes and rejects empty or invalid ones', function () {
    $owner = User::factory()->create(['email' => 'owner@example.com', 'email_verified_at' => now()]);
    allowCeUser($owner);
    $this->actingAs($owner);

    Http::fake([
        'http://ollama.local:11434/*' => Http::response([
            'model' => 'llama3.2:3b',
            'message' => [
                'role' => 'assistant',
                'content' => json_encode(['topic' => 'design', 'purpose' => 'publication'], JSON_THROW_ON_ERROR),
            ],
            'done' => true,
            'done_reason' => 'stop',
            'prompt_eval_count' => 10,
            'eval_count' => 5,
        ], 200),
    ]);

    Livewire::test(AiSettingsComponent::class)
        ->call('connect', AiProvider::Ollama->value, null, 'http://ollama.local:11434', 'llama3.2:3b')
        ->assertHasNoErrors();

    foreach (['library/llama3.2:3b', str_repeat('a', 200)] as $validModel) {
        Livewire::test(AiSettingsComponent::class)
            ->call('updateConnection', AiProvider::Ollama->value, null, 'http://ollama.local:11434', $validModel)
            ->assertHasNoErrors();
    }

    foreach (['', 'llama 3.2', 'llama3.2?foo=1', 'llama3.2#tag', str_repeat('a', 201)] as $badModel) {
        Livewire::test(AiSettingsComponent::class)
            ->call('updateConnection', AiProvider::Ollama->value, null, 'http://ollama.local:11434', $badModel)
            ->assertHasErrors(['model']);
    }

    Http::assertSentCount(3);
});

it('refuses typed API keys containing spaces or non-ASCII characters on connect and edit', function (string $badKey) {
    config(['prism.providers.gemini.api_key' => '']);

    $owner = User::factory()->create(['email' => 'owner@example.com', 'email_verified_at' => now()]);
    allowCeUser($owner);
    $this->actingAs($owner);

    Livewire::test(AiSettingsComponent::class)
        ->call('connect', 'gemini', $badKey, null, null)
        ->assertHasErrors(['apiKey']);

    expect(AiSetting::where('provider', 'gemini')->exists())->toBeFalse();

    app(AiSettings::class)->save(AiProvider::Gemini, 'fake-valid-key-1234', null, null);

    Livewire::test(AiSettingsComponent::class)
        ->call('updateConnection', 'gemini', $badKey, null, null)
        ->assertHasErrors(['apiKey']);

    expect(app(AiSettings::class)->resolve(AiProvider::Gemini)->apiKey)->toBe('fake-valid-key-1234');
    Http::assertNothingSent();
})->with([
    'space' => ['fake key with spaces'],
    'non-ascii' => ['fake-key-éñø-1234'],
    'newline' => ["fake-key\n1234"],
]);

it('directs the owner to Settings > AI and shows a non-owner message when AI is unconfigured in SourceSettings', function () {
    config(['prism.providers.gemini.api_key' => '']);

    $owner = User::factory()->create(['email' => 'owner@example.com', 'preferences' => []]);
    $member = User::factory()->create(['email' => 'member@example.com', 'preferences' => []]);
    allowCeUser($owner, $member);

    $this->actingAs($owner);
    $ownerHtml = Livewire::test(SourceSettings::class)
        ->assertDontSee('GEMINI_API_KEY')
        ->assertSee('Set up AI in')
        ->assertDontSee('AI is not available right now.')
        ->html();

    expect($ownerHtml)->toContain('settings-select')
        ->and($ownerHtml)->toContain(route('settings.index', ['page' => 'system']));

    $this->actingAs($member);
    $memberHtml = Livewire::test(SourceSettings::class)
        ->assertDontSee('GEMINI_API_KEY')
        ->assertSee('AI is not available right now.')
        ->assertDontSee('Set up AI in')
        ->html();

    expect($memberHtml)->not->toContain('settings-select')
        ->and($memberHtml)->not->toContain(route('settings.index', ['page' => 'system']));
});

it('keeps the active provider active when an inactive provider is disconnected', function () {
    config(['prism.providers.gemini.api_key' => 'fake-env-key-1234']);

    $owner = User::factory()->create(['email' => 'owner@example.com', 'email_verified_at' => now()]);
    allowCeUser($owner);
    $this->actingAs($owner);

    $aiSettings = app(AiSettings::class);
    $aiSettings->save(AiProvider::Gemini, 'fake-key-gemini-1111', null, null);
    $aiSettings->save(AiProvider::Ollama, null, 'http://ollama.local:11434', 'llama3.2:3b');

    Livewire::test(AiSettingsComponent::class)
        ->assertSee('In use')
        ->call('disconnect', 'gemini')
        ->assertHasNoErrors()
        ->assertDispatched('ai-settings-updated');

    expect($aiSettings->activeProvider())->toBe(AiProvider::Ollama)
        ->and($aiSettings->isConfigured())->toBeTrue()
        ->and($aiSettings->resolve(AiProvider::Gemini)->origin)->toBe('env');
});
