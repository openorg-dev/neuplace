<?php

declare(strict_types=1);

use App\Enums\AiProvider;
use App\Jobs\BackfillSourceClassificationJob;
use App\Livewire\Settings\AiSettings as AiSettingsComponent;
use App\Livewire\Settings\SourceSettings;
use App\Models\AiSetting;
use App\Models\User;
use App\Services\Ai\AiConnectionHealth;
use App\Services\Ai\AiSettings;
use App\Services\Tagging\DTO\ClassificationInput;
use App\Services\Tagging\PrismSourceClassifier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

uses(RefreshDatabase::class);

function fakeJourneyGeminiOkResponse(string $topic = 'design', string $purpose = 'publication'): array
{
    return [
        'candidates' => [
            [
                'content' => [
                    'parts' => [
                        ['text' => json_encode(['topic' => $topic, 'purpose' => $purpose], JSON_THROW_ON_ERROR)],
                    ],
                ],
                'finishReason' => 'STOP',
            ],
        ],
        'modelVersion' => 'gemini-test',
        'usageMetadata' => ['promptTokenCount' => 10, 'candidatesTokenCount' => 5],
    ];
}

beforeEach(function () {
    Http::preventStrayRequests();
    Bus::fake([BackfillSourceClassificationJob::class]);
});

it('walks the owner through no key, connect, enable auto tagging, change key, disconnect, and auto tagging off without reloading', function () {
    config(['prism.providers.gemini.api_key' => '']);

    Http::fake([
        'https://generativelanguage.googleapis.com/*' => Http::response(fakeJourneyGeminiOkResponse(), 200),
    ]);

    $owner = User::factory()->create(['email' => 'owner@example.com', 'preferences' => []]);
    allowCeUser($owner);
    $this->actingAs($owner);

    $resolver = app(AiSettings::class);

    // 1. No key configured: Content section cannot enable Auto Tagging
    expect($resolver->isConfigured())->toBeFalse()
        ->and($resolver->resolve()->origin)->toBeNull()
        ->and($resolver->resolve()->apiKey)->toBeNull();

    $content = Livewire::test(SourceSettings::class)
        ->assertSet('auto_tagging', false)
        ->assertDontSee('GEMINI_API_KEY')
        ->set('auto_tagging', true)
        ->assertSet('showAutoTaggingModal', false)
        ->assertSet('auto_tagging', false);

    // 2. Owner connects Gemini in Settings > AI
    $ai = Livewire::test(AiSettingsComponent::class)
        ->call('connect', 'gemini', 'fake-key-settings-1111', null, null)
        ->assertHasNoErrors()
        ->assertDispatched('ai-settings-updated')
        ->assertSee('In use')
        ->assertSee('1111')
        ->assertDontSee('fake-key-settings-1111');

    expect(json_encode($ai->snapshot))->not->toContain('fake-key-settings-1111');

    expect($resolver->isConfigured())->toBeTrue()
        ->and($resolver->resolve()->origin)->toBe('settings')
        ->and($resolver->resolve()->apiKey)->toBe('fake-key-settings-1111');

    // 3. Content section reacts to ai-settings-updated without a page reload and allows enabling Auto Tagging
    $content
        ->dispatch('ai-settings-updated')
        ->call('openAutoTaggingModal')
        ->assertSet('showAutoTaggingModal', true)
        ->call('confirmAutoTagging')
        ->assertSet('auto_tagging', true);

    expect($owner->fresh()->preferences['auto_tagging'])->toBeTrue();

    // 4. Owner rotates the key in Settings > AI; Auto Tagging stays available and on
    $ai
        ->call('updateConnection', 'gemini', 'fake-key-settings-2222', null, null)
        ->assertHasNoErrors()
        ->assertDispatched('ai-settings-updated')
        ->assertSee('2222')
        ->assertDontSee('fake-key-settings-2222');

    expect(json_encode($ai->snapshot))->not->toContain('fake-key-settings-2222');

    expect($resolver->isConfigured())->toBeTrue()
        ->and($resolver->resolve()->origin)->toBe('settings')
        ->and($resolver->resolve()->apiKey)->toBe('fake-key-settings-2222');

    $content
        ->dispatch('ai-settings-updated')
        ->assertSet('auto_tagging', true);

    // 5. Owner disconnects Gemini; Content keeps the stored preference, shows setup notice, and allows turning off
    $ai
        ->call('disconnect', 'gemini')
        ->assertHasNoErrors()
        ->assertDispatched('ai-settings-updated')
        ->assertDontSee('In use');

    expect(json_encode($ai->snapshot))->not->toContain('fake-key-settings-2222');

    expect($resolver->isConfigured())->toBeFalse()
        ->and($resolver->resolve()->origin)->toBeNull()
        ->and($resolver->resolve()->apiKey)->toBeNull()
        ->and(AiSetting::where('provider', 'gemini')->value('api_key'))->toBeNull();

    $content
        ->dispatch('ai-settings-updated')
        ->assertSet('auto_tagging', true)
        ->assertSee('Set up AI in')
        ->set('auto_tagging', false)
        ->assertSet('auto_tagging', false)
        ->set('auto_tagging', true)
        ->assertSet('showAutoTaggingModal', false)
        ->assertSet('auto_tagging', false);

    Http::assertSentCount(2);
});

it('keeps Auto Tagging available on the .env key before edit, during override, and after Settings removal', function () {
    config(['prism.providers.gemini.api_key' => 'fake-key-env-9999']);

    Http::fake([
        'https://generativelanguage.googleapis.com/*' => Http::response(fakeJourneyGeminiOkResponse(), 200),
    ]);

    $owner = User::factory()->create(['email' => 'owner@example.com', 'preferences' => []]);
    allowCeUser($owner);
    $this->actingAs($owner);

    $resolver = app(AiSettings::class);
    $health = app(AiConnectionHealth::class);

    // 1. Starts configured from .env; once tested healthy, Auto Tagging can be turned on immediately
    expect($resolver->isConfigured())->toBeTrue()
        ->and($resolver->resolve()->origin)->toBe('env')
        ->and($resolver->resolve()->apiKey)->toBe('fake-key-env-9999');

    $health->record($resolver->resolve(), null);

    $content = Livewire::test(SourceSettings::class)
        ->assertSet('auto_tagging', false)
        ->call('openAutoTaggingModal')
        ->assertSet('showAutoTaggingModal', true)
        ->call('confirmAutoTagging')
        ->assertSet('auto_tagging', true);

    // 2. Editing Gemini with a Settings key takes over from .env
    $ai = Livewire::test(AiSettingsComponent::class)
        ->call('updateConnection', 'gemini', 'fake-key-settings-3333', null, null)
        ->assertHasNoErrors()
        ->assertDispatched('ai-settings-updated')
        ->assertSee('3333')
        ->assertDontSee('fake-key-settings-3333');

    expect($resolver->resolve()->origin)->toBe('settings')
        ->and($resolver->resolve()->apiKey)->toBe('fake-key-settings-3333');

    $content
        ->dispatch('ai-settings-updated')
        ->assertSet('auto_tagging', true);

    // 3. Removing the saved key falls back to .env; Auto Tagging stays available and enabled
    $ai
        ->call('disconnect', 'gemini')
        ->assertHasNoErrors()
        ->assertDispatched('ai-settings-updated');

    expect($resolver->isConfigured())->toBeTrue()
        ->and($resolver->resolve()->origin)->toBe('env')
        ->and($resolver->resolve()->apiKey)->toBe('fake-key-env-9999');

    $content
        ->dispatch('ai-settings-updated')
        ->assertSet('auto_tagging', true);

    // Turning Auto Tagging off works, and once the .env key is tested again it can be turned back on
    $content
        ->set('auto_tagging', false)
        ->assertSet('auto_tagging', false);

    $ai->call('testConnection', 'gemini')->assertHasNoErrors();

    $content
        ->dispatch('ai-settings-updated')
        ->call('openAutoTaggingModal')
        ->assertSet('showAutoTaggingModal', true)
        ->call('confirmAutoTagging')
        ->assertSet('auto_tagging', true);

    Http::assertSentCount(2);
});

it('handles connect, edit model only, disconnect, and connect again cleanly while preserving the stored key', function () {
    config([
        'prism.providers.gemini.api_key' => '',
        'tagging.model' => 'gemini-2.5-flash-lite',
    ]);

    Http::fake([
        'https://generativelanguage.googleapis.com/*' => Http::response(fakeJourneyGeminiOkResponse(), 200),
    ]);

    $owner = User::factory()->create(['email' => 'owner@example.com', 'preferences' => []]);
    allowCeUser($owner);
    $this->actingAs($owner);

    $resolver = app(AiSettings::class);
    $ai = Livewire::test(AiSettingsComponent::class);

    // Connect initial key and custom model
    $ai
        ->call('connect', 'gemini', '  fake-key-settings-4444  ', null, 'gemini-2.5-flash')
        ->assertHasNoErrors()
        ->assertDispatched('ai-settings-updated')
        ->assertDontSee('fake-key-settings-4444');

    expect($resolver->isConfigured())->toBeTrue()
        ->and($resolver->resolve()->origin)->toBe('settings')
        ->and($resolver->resolve()->apiKey)->toBe('fake-key-settings-4444')
        ->and($resolver->resolve()->model)->toBe('gemini-2.5-flash');

    // Edit with empty apiKey keeps the stored key and updates the model (clearing model falls back to default)
    $ai
        ->call('updateConnection', 'gemini', '', null, '')
        ->assertHasNoErrors()
        ->assertDispatched('ai-settings-updated');

    expect($resolver->isConfigured())->toBeTrue()
        ->and($resolver->resolve()->apiKey)->toBe('fake-key-settings-4444')
        ->and($resolver->resolve()->model)->toBe('gemini-2.5-flash-lite');

    // Disconnect
    $ai
        ->call('disconnect', 'gemini')
        ->assertHasNoErrors()
        ->assertDispatched('ai-settings-updated');

    expect($resolver->isConfigured())->toBeFalse()
        ->and($resolver->resolve()->origin)->toBeNull()
        ->and($resolver->resolve()->apiKey)->toBeNull();

    // Connect again after disconnect
    $ai
        ->call('connect', 'gemini', 'fake-key-settings-5555', null, 'gemini-2.5-pro')
        ->assertHasNoErrors()
        ->assertDispatched('ai-settings-updated')
        ->assertSee('5555')
        ->assertDontSee('fake-key-settings-5555');

    expect($resolver->isConfigured())->toBeTrue()
        ->and($resolver->resolve()->origin)->toBe('settings')
        ->and($resolver->resolve()->apiKey)->toBe('fake-key-settings-5555')
        ->and($resolver->resolve()->model)->toBe('gemini-2.5-pro');

    Http::assertSentCount(3);
});

it('updates only a model when the key lives in .env, uses the .env key with that model, and returns to default when cleared', function () {
    config([
        'prism.providers.gemini.api_key' => 'fake-key-env-only-1234',
        'tagging.model' => 'gemini-2.5-flash-lite',
    ]);

    $owner = User::factory()->create(['email' => 'owner@example.com', 'preferences' => []]);
    allowCeUser($owner);
    $this->actingAs($owner);

    Http::fake([
        'https://generativelanguage.googleapis.com/*' => Http::response(fakeJourneyGeminiOkResponse(), 200),
    ]);

    $resolver = app(AiSettings::class);
    $ai = Livewire::test(AiSettingsComponent::class);

    // Edit custom model without typing an API key
    $ai
        ->call('updateConnection', 'gemini', '', null, 'gemini-2.5-flash')
        ->assertHasNoErrors()
        ->assertDispatched('ai-settings-updated');

    expect($resolver->isConfigured())->toBeTrue()
        ->and($resolver->resolve()->origin)->toBe('env')
        ->and($resolver->resolve()->apiKey)->toBe('fake-key-env-only-1234')
        ->and($resolver->resolve()->model)->toBe('gemini-2.5-flash');

    $input = new ClassificationInput(
        name: 'Design Weekly',
        domain: 'designweekly.example.com',
        kind: 'newsletter',
        description: 'Weekly design commentary.',
    );

    $firstResult = app(PrismSourceClassifier::class)->classify($input, $resolver->resolve());
    expect($firstResult->isFailure())->toBeFalse();

    Http::assertSent(function (Request $request): bool {
        return $request->header('x-goog-api-key') === ['fake-key-env-only-1234']
            && str_contains($request->url(), 'models/gemini-2.5-flash:generateContent');
    });

    // Clear the model; falls back to the default config model while still using the .env key
    $ai
        ->call('updateConnection', 'gemini', '', null, '')
        ->assertHasNoErrors()
        ->assertDispatched('ai-settings-updated');

    expect($resolver->resolve()->origin)->toBe('env')
        ->and($resolver->resolve()->apiKey)->toBe('fake-key-env-only-1234')
        ->and($resolver->resolve()->model)->toBe('gemini-2.5-flash-lite');

    $secondResult = app(PrismSourceClassifier::class)->classify($input, $resolver->resolve());
    expect($secondResult->isFailure())->toBeFalse();

    Http::assertSent(function (Request $request): bool {
        return $request->header('x-goog-api-key') === ['fake-key-env-only-1234']
            && str_contains($request->url(), 'models/gemini-2.5-flash-lite:generateContent');
    });
});

it('walks the owner through connecting, switching, switching back, and disconnecting providers', function () {
    config([
        'prism.providers.gemini.api_key' => '',
        'tagging.model' => 'gemini-2.5-flash-lite',
    ]);

    $owner = User::factory()->create(['email' => 'owner@example.com', 'preferences' => []]);
    allowCeUser($owner);
    $this->actingAs($owner);

    Http::fake([
        'https://generativelanguage.googleapis.com/*' => Http::response(fakeJourneyGeminiOkResponse('software_development', 'publication'), 200),
        'http://ollama.local:11434/*' => Http::response([
            'model' => 'llama3.2:3b',
            'message' => [
                'role' => 'assistant',
                'content' => json_encode(['topic' => 'software_development', 'purpose' => 'publication'], JSON_THROW_ON_ERROR),
            ],
            'done' => true,
            'done_reason' => 'stop',
            'prompt_eval_count' => 10,
            'eval_count' => 5,
        ], 200),
    ]);

    $resolver = app(AiSettings::class);
    $geminiKey = 'fake-journey-gemini-1111';

    // 1. Connect Gemini first: becomes active
    $ai = Livewire::test(AiSettingsComponent::class)
        ->call('connect', 'gemini', $geminiKey, null, 'gemini-2.5-flash')
        ->assertHasNoErrors()
        ->assertDispatched('ai-settings-updated')
        ->assertSee('In use')
        ->assertDontSee($geminiKey);

    expect(json_encode($ai->snapshot))->not->toContain($geminiKey)
        ->and($resolver->activeProvider())->toBe(AiProvider::Gemini);

    // 2. Connect Ollama: stores Ollama, keeps Gemini in use
    $ai
        ->call('connect', 'ollama', null, 'http://ollama.local:11434', 'llama3.2:3b')
        ->assertHasNoErrors()
        ->assertDispatched('ai-settings-updated')
        ->assertDontSee($geminiKey);

    expect(json_encode($ai->snapshot))->not->toContain($geminiKey)
        ->and($resolver->activeProvider())->toBe(AiProvider::Gemini)
        ->and($resolver->resolve(AiProvider::Ollama)->isConfigured())->toBeTrue();

    // 3. Use Ollama: activates Ollama with url and llama3.2:3b
    $ai
        ->call('useProvider', 'ollama')
        ->assertHasNoErrors()
        ->assertDispatched('ai-settings-updated');

    expect($resolver->activeProvider())->toBe(AiProvider::Ollama)
        ->and($resolver->resolve()->url)->toBe('http://ollama.local:11434')
        ->and($resolver->resolve()->model)->toBe('llama3.2:3b');

    // 4. Switch back to Gemini: preserves stored key and model, never exposes key
    $ai
        ->call('useProvider', 'gemini')
        ->assertHasNoErrors()
        ->assertDispatched('ai-settings-updated')
        ->assertDontSee($geminiKey);

    expect(json_encode($ai->snapshot))->not->toContain($geminiKey)
        ->and($resolver->activeProvider())->toBe(AiProvider::Gemini)
        ->and($resolver->resolve()->apiKey)->toBe($geminiKey)
        ->and($resolver->resolve()->model)->toBe('gemini-2.5-flash');

    // 5. Disconnect the active provider (Gemini) while Ollama is configured: clears it and does NOT switch to Ollama
    $ai
        ->call('disconnect', 'gemini')
        ->assertHasNoErrors()
        ->assertDispatched('ai-settings-updated')
        ->assertDontSee('In use')
        ->assertDontSee($geminiKey);

    expect(json_encode($ai->snapshot))->not->toContain($geminiKey)
        ->and($resolver->activeProvider())->toBe(AiProvider::Gemini)
        ->and($resolver->isConfigured())->toBeFalse()
        ->and($resolver->resolve(AiProvider::Ollama)->isConfigured())->toBeTrue();

    // 6. Reconnect Gemini, then disconnect the inactive provider (Ollama): Gemini stays active and working
    $ai
        ->call('connect', 'gemini', $geminiKey, null, 'gemini-2.5-flash')
        ->assertHasNoErrors()
        ->call('disconnect', 'ollama')
        ->assertHasNoErrors()
        ->assertDispatched('ai-settings-updated');

    expect($resolver->activeProvider())->toBe(AiProvider::Gemini)
        ->and($resolver->isConfigured())->toBeTrue()
        ->and($resolver->resolve()->apiKey)->toBe($geminiKey)
        ->and($resolver->resolve(AiProvider::Ollama)->isConfigured())->toBeFalse();
});

it('clears an old field error once the field is corrected and the owner retries connect', function () {
    Http::fake(['http://ollama.local:11434/*' => Http::response('', 500)]);

    $owner = User::factory()->create(['email' => 'owner@example.com', 'email_verified_at' => now()]);
    allowCeUser($owner);
    $this->actingAs($owner);

    Livewire::test(AiSettingsComponent::class)
        ->call('connect', 'ollama', null, 'http://user:pass@ollama.local:11434', 'llama3.2:3b')
        ->assertHasErrors(['url'])
        ->call('connect', 'ollama', null, 'http://ollama.local:11434', 'llama3.2:3b')
        ->assertHasNoErrors(['url'])
        ->assertDontSee('without credentials');
});
