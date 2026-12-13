<?php

declare(strict_types=1);

use App\Enums\AiProvider;
use App\Livewire\Settings\AiSettings as AiSettingsComponent;
use App\Livewire\Settings\SourceSettings;
use App\Models\AiSetting;
use App\Models\User;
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

    // Owner sees the AI nav item, deep link, and viewer section
    $this->actingAs($owner);

    $ownerGroups = require resource_path('views/settings/partials/_nav-groups.php');
    $ownerSectionIds = collect($ownerGroups)->pluck('items')->flatten(1)->pluck('id')->all();
    expect($ownerSectionIds)->toContain('ai');

    $this->get('/settings/ai')->assertOk();

    $ownerViewerHtml = $this->get(route('settings.viewer', ['page' => 'ai']))->assertOk()->getContent();
    expect(initialSettingsSectionFromHtml($ownerViewerHtml))->toBe('ai')
        ->and($ownerViewerHtml)->toContain('id="ai"');

    // Refreshing /settings/ai keeps the owner on the AI section
    $refreshedHtml = $this->get(route('settings.viewer', ['page' => 'ai']))->assertOk()->getContent();
    expect(initialSettingsSectionFromHtml($refreshedHtml))->toBe('ai');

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

    foreach (['save', 'remove', 'testConnection'] as $action) {
        allowCeUser($owner, $member);
        $component = Livewire::test(AiSettingsComponent::class)->assertOk();

        if ($action === 'save') {
            $component->set('provider', 'gemini')->set('apiKey', 'fake-key-settings-7777');
        }

        allowCeUser($member, $owner);
        $component->call($action)->assertStatus(403);
    }

    // Changing the provider loads another provider's stored address and model, so it is guarded too
    allowCeUser($owner, $member);
    $component = Livewire::test(AiSettingsComponent::class)->assertOk();
    allowCeUser($member, $owner);
    $component->set('provider', 'ollama')->assertStatus(403);

    expect(AiSetting::count())->toBe(0);
    Http::assertNothingSent();
});

it('never exposes the stored key in HTML, Livewire snapshot, model serialization, or plaintext database storage for any provider', function (string $providerValue, string $providerLabel, string $secretKey, string $lastFour) {
    config(['prism.providers.gemini.api_key' => '']);

    Http::fake([
        'https://generativelanguage.googleapis.com/*' => Http::response([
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
        ], 200),
    ]);

    $owner = User::factory()->create(['email' => 'owner@example.com', 'email_verified_at' => now()]);
    allowCeUser($owner);
    $this->actingAs($owner);

    $component = Livewire::test(AiSettingsComponent::class)
        ->set('provider', $providerValue)
        ->set('apiKey', $secretKey)
        ->call('save')
        ->assertHasNoErrors()
        ->assertSet('apiKey', '')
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

    // Rendered page and Livewire snapshot show only last four characters, never the full key
    $freshComponent = Livewire::test(AiSettingsComponent::class)
        ->assertOk()
        ->assertSee($providerLabel)
        ->assertSee($lastFour)
        ->assertDontSee($secretKey);

    expect(json_encode($freshComponent->snapshot))->not->toContain($secretKey);

    // Switching to another provider and back never leaks the key
    $freshComponent
        ->set('provider', 'ollama')
        ->assertDontSee($secretKey);
    expect(json_encode($freshComponent->snapshot))->not->toContain($secretKey);

    $freshComponent
        ->set('provider', $providerValue)
        ->assertDontSee($secretKey);
    expect(json_encode($freshComponent->snapshot))->not->toContain($secretKey);

    // Removing the key never leaks it into HTML or snapshot
    $freshComponent
        ->call('remove')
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
        ->set('provider', $badProvider)
        ->call('save')
        ->assertHasErrors(['provider']);

    Livewire::test(AiSettingsComponent::class)
        ->set('provider', $badProvider)
        ->call('testConnection')
        ->assertHasErrors(['provider']);

    Livewire::test(AiSettingsComponent::class)
        ->set('provider', $badProvider)
        ->call('remove')
        ->assertHasErrors(['provider']);

    expect(AiSetting::count())->toBe(0);
    Http::assertNothingSent();
})->with([
    'unknown name' => ['openrouter'],
    'removed openai' => ['openai'],
    'removed anthropic' => ['anthropic'],
    'empty' => [''],
    'traversal' => ['../gemini'],
]);

it('refuses invalid model names with path characters, query characters, spaces, or excessive length on save and test', function (string $badModel) {
    config(['prism.providers.gemini.api_key' => '']);

    $owner = User::factory()->create(['email' => 'owner@example.com', 'email_verified_at' => now()]);
    allowCeUser($owner);
    $this->actingAs($owner);

    Livewire::test(AiSettingsComponent::class)
        ->set('apiKey', 'fake-key-settings-1234')
        ->set('model', $badModel)
        ->call('save')
        ->assertHasErrors(['model']);

    expect(AiSetting::where('provider', 'gemini')->exists())->toBeFalse();

    Livewire::test(AiSettingsComponent::class)
        ->set('apiKey', 'fake-key-settings-1234')
        ->set('model', $badModel)
        ->call('testConnection')
        ->assertHasErrors(['model']);

    Http::assertNothingSent();
})->with([
    'slash' => ['gemini-2.5-flash/extra'],
    'query' => ['gemini-2.5-flash?key=1'],
    'space' => ['gemini 2.5 flash'],
    'hash' => ['gemini-2.5-flash#frag'],
    'too long' => [str_repeat('a', 101)],
]);

it('validates Ollama addresses and rejects non-HTTP schemes and URLs with user info on save and test', function (string $badUrl) {
    $owner = User::factory()->create(['email' => 'owner@example.com', 'email_verified_at' => now()]);
    allowCeUser($owner);
    $this->actingAs($owner);

    Livewire::test(AiSettingsComponent::class)
        ->set('provider', AiProvider::Ollama->value)
        ->set('url', $badUrl)
        ->set('model', 'llama3.2:3b')
        ->call('save')
        ->assertHasErrors(['url']);

    expect(AiSetting::where('provider', 'ollama')->exists())->toBeFalse();

    Livewire::test(AiSettingsComponent::class)
        ->set('provider', AiProvider::Ollama->value)
        ->set('url', $badUrl)
        ->set('model', 'llama3.2:3b')
        ->call('testConnection')
        ->assertHasErrors(['url']);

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

    foreach (['llama3.2:3b', 'library/llama3.2:3b', str_repeat('a', 200)] as $validModel) {
        Livewire::test(AiSettingsComponent::class)
            ->set('provider', AiProvider::Ollama->value)
            ->set('url', 'http://ollama.local:11434')
            ->set('model', $validModel)
            ->call('save')
            ->assertHasNoErrors();
    }

    foreach (['', 'llama 3.2', 'llama3.2?foo=1', 'llama3.2#tag', str_repeat('a', 201)] as $badModel) {
        Livewire::test(AiSettingsComponent::class)
            ->set('provider', AiProvider::Ollama->value)
            ->set('url', 'http://ollama.local:11434')
            ->set('model', $badModel)
            ->call('save')
            ->assertHasErrors(['model']);
    }

    Http::assertSentCount(3);
});

it('refuses typed API keys containing spaces or non-ASCII characters on save and test', function (string $badKey) {
    config(['prism.providers.gemini.api_key' => '']);

    $owner = User::factory()->create(['email' => 'owner@example.com', 'email_verified_at' => now()]);
    allowCeUser($owner);
    $this->actingAs($owner);

    Livewire::test(AiSettingsComponent::class)
        ->set('apiKey', $badKey)
        ->call('save')
        ->assertHasErrors(['apiKey']);

    expect(AiSetting::where('provider', 'gemini')->exists())->toBeFalse();

    Livewire::test(AiSettingsComponent::class)
        ->set('apiKey', $badKey)
        ->call('testConnection')
        ->assertHasErrors(['apiKey']);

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
        ->and($ownerHtml)->toContain(route('settings.index', ['page' => 'ai']));

    $this->actingAs($member);
    $memberHtml = Livewire::test(SourceSettings::class)
        ->assertDontSee('GEMINI_API_KEY')
        ->assertSee('AI is not available right now.')
        ->assertDontSee('Set up AI in')
        ->html();

    expect($memberHtml)->not->toContain('settings-select')
        ->and($memberHtml)->not->toContain(route('settings.index', ['page' => 'ai']));
});

it('names the active provider while another one is viewed and keeps it active when the viewed one is removed', function () {
    config(['prism.providers.gemini.api_key' => 'fake-env-key-1234']);

    $owner = User::factory()->create(['email' => 'owner@example.com', 'email_verified_at' => now()]);
    allowCeUser($owner);
    $this->actingAs($owner);

    $aiSettings = app(\App\Services\Ai\AiSettings::class);
    $aiSettings->save(AiProvider::Gemini, 'fake-key-gemini-1111', null, null);
    $aiSettings->save(AiProvider::Ollama, null, 'http://ollama.local:11434', 'llama3.2:3b');

    Livewire::test(AiSettingsComponent::class)
        ->assertSet('provider', 'ollama')
        ->assertDontSee('Save to switch.')
        ->set('provider', 'gemini')
        ->assertSee('Active: Ollama. Save to switch.')
        ->call('remove')
        ->assertSee('Saved settings removed.')
        ->assertDontSee('The .env key is now active.');

    expect($aiSettings->activeProvider())->toBe(AiProvider::Ollama)
        ->and($aiSettings->isConfigured())->toBeTrue();
});
