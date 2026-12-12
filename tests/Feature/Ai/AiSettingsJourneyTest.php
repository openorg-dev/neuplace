<?php

declare(strict_types=1);

use App\Jobs\BackfillSourceClassificationJob;
use App\Livewire\Settings\AiSettings as AiSettingsComponent;
use App\Livewire\Settings\SourceSettings;
use App\Models\AiSetting;
use App\Models\User;
use App\Services\Ai\AiSettings;
use App\Services\Tagging\DTO\ClassificationInput;
use App\Services\Tagging\GeminiSourceClassifier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    Http::preventStrayRequests();
    Bus::fake([BackfillSourceClassificationJob::class]);
});

it('walks the owner through no key, save, enable auto tagging, change key, remove, and auto tagging off without reloading', function () {
    config(['prism.providers.gemini.api_key' => '']);

    $owner = User::factory()->create(['email' => 'owner@example.com', 'preferences' => []]);
    allowCeUser($owner);
    $this->actingAs($owner);

    $resolver = app(AiSettings::class);

    // 1. No key configured: Content section cannot enable Auto Tagging
    expect($resolver->isConfigured())->toBeFalse()
        ->and($resolver->origin())->toBeNull()
        ->and($resolver->apiKey())->toBeNull();

    $content = Livewire::test(SourceSettings::class)
        ->assertSet('auto_tagging', false)
        ->assertDontSee('GEMINI_API_KEY')
        ->set('auto_tagging', true)
        ->assertSet('showAutoTaggingModal', false)
        ->assertSet('auto_tagging', false);

    // 2. Owner saves a key in Settings > AI
    $ai = Livewire::test(AiSettingsComponent::class)
        ->set('apiKey', 'fake-key-settings-1111')
        ->call('save')
        ->assertHasNoErrors()
        ->assertDispatched('ai-settings-updated')
        ->assertSet('apiKey', '')
        ->assertSee('1111')
        ->assertDontSee('fake-key-settings-1111');

    expect($resolver->isConfigured())->toBeTrue()
        ->and($resolver->origin())->toBe('settings')
        ->and($resolver->apiKey())->toBe('fake-key-settings-1111');

    // 3. Content section reacts to ai-settings-updated without a page reload and allows enabling Auto Tagging
    $content
        ->dispatch('ai-settings-updated')
        ->set('auto_tagging', true)
        ->assertSet('showAutoTaggingModal', true)
        ->call('confirmAutoTagging')
        ->assertSet('auto_tagging', true);

    expect($owner->fresh()->preferences['auto_tagging'])->toBeTrue();

    // 4. Owner changes the key in Settings > AI; Auto Tagging stays available and on
    $ai
        ->set('apiKey', 'fake-key-settings-2222')
        ->call('save')
        ->assertHasNoErrors()
        ->assertDispatched('ai-settings-updated')
        ->assertSet('apiKey', '')
        ->assertSee('2222')
        ->assertDontSee('fake-key-settings-2222');

    expect($resolver->isConfigured())->toBeTrue()
        ->and($resolver->origin())->toBe('settings')
        ->and($resolver->apiKey())->toBe('fake-key-settings-2222');

    $content
        ->dispatch('ai-settings-updated')
        ->assertSet('auto_tagging', true);

    // 5. Owner removes the key; Content section reacts without reload and turns Auto Tagging off
    $ai
        ->call('remove')
        ->assertHasNoErrors()
        ->assertDispatched('ai-settings-updated')
        ->assertSet('apiKey', '');

    expect($resolver->isConfigured())->toBeFalse()
        ->and($resolver->origin())->toBeNull()
        ->and($resolver->apiKey())->toBeNull()
        ->and(AiSetting::where('provider', 'gemini')->value('api_key'))->toBeNull();

    $content
        ->dispatch('ai-settings-updated')
        ->assertSet('auto_tagging', false)
        ->set('auto_tagging', true)
        ->assertSet('showAutoTaggingModal', false)
        ->assertSet('auto_tagging', false);

    Http::assertNothingSent();
});

it('keeps Auto Tagging available on the .env key before save, during override, and after Settings removal', function () {
    config(['prism.providers.gemini.api_key' => 'fake-key-env-9999']);

    $owner = User::factory()->create(['email' => 'owner@example.com', 'preferences' => []]);
    allowCeUser($owner);
    $this->actingAs($owner);

    $resolver = app(AiSettings::class);

    // 1. Starts configured from .env; Auto Tagging can be turned on immediately
    expect($resolver->isConfigured())->toBeTrue()
        ->and($resolver->origin())->toBe('env')
        ->and($resolver->apiKey())->toBe('fake-key-env-9999');

    $content = Livewire::test(SourceSettings::class)
        ->assertSet('auto_tagging', false)
        ->set('auto_tagging', true)
        ->assertSet('showAutoTaggingModal', true)
        ->call('confirmAutoTagging')
        ->assertSet('auto_tagging', true);

    // 2. Saving a Settings key takes over from .env
    $ai = Livewire::test(AiSettingsComponent::class)
        ->set('apiKey', 'fake-key-settings-3333')
        ->call('save')
        ->assertHasNoErrors()
        ->assertDispatched('ai-settings-updated')
        ->assertSet('apiKey', '')
        ->assertSee('3333')
        ->assertDontSee('fake-key-settings-3333');

    expect($resolver->origin())->toBe('settings')
        ->and($resolver->apiKey())->toBe('fake-key-settings-3333');

    $content
        ->dispatch('ai-settings-updated')
        ->assertSet('auto_tagging', true);

    // 3. Removing the Settings key falls back to .env; Auto Tagging stays available and enabled
    $ai
        ->call('remove')
        ->assertHasNoErrors()
        ->assertDispatched('ai-settings-updated');

    expect($resolver->isConfigured())->toBeTrue()
        ->and($resolver->origin())->toBe('env')
        ->and($resolver->apiKey())->toBe('fake-key-env-9999');

    $content
        ->dispatch('ai-settings-updated')
        ->assertSet('auto_tagging', true);

    // Turning Auto Tagging off and back on still works on the .env key
    $content
        ->set('auto_tagging', false)
        ->assertSet('auto_tagging', false)
        ->set('auto_tagging', true)
        ->assertSet('showAutoTaggingModal', true)
        ->call('confirmAutoTagging')
        ->assertSet('auto_tagging', true);

    Http::assertNothingSent();
});

it('handles save, remove, and save again cleanly while preserving the stored key when saving only the model', function () {
    config([
        'prism.providers.gemini.api_key' => '',
        'tagging.model' => 'gemini-2.5-flash-lite',
    ]);

    $owner = User::factory()->create(['email' => 'owner@example.com', 'preferences' => []]);
    allowCeUser($owner);
    $this->actingAs($owner);

    $resolver = app(AiSettings::class);
    $ai = Livewire::test(AiSettingsComponent::class);

    // Save initial key and custom model
    $ai
        ->set('apiKey', '  fake-key-settings-4444  ')
        ->set('model', 'gemini-2.5-flash')
        ->call('save')
        ->assertHasNoErrors()
        ->assertDispatched('ai-settings-updated')
        ->assertSet('apiKey', '');

    expect($resolver->isConfigured())->toBeTrue()
        ->and($resolver->origin())->toBe('settings')
        ->and($resolver->apiKey())->toBe('fake-key-settings-4444')
        ->and($resolver->model())->toBe('gemini-2.5-flash');

    // Save with empty apiKey keeps the stored key and updates the model (clearing model falls back to default)
    $ai
        ->set('apiKey', '')
        ->set('model', '')
        ->call('save')
        ->assertHasNoErrors()
        ->assertDispatched('ai-settings-updated')
        ->assertSet('apiKey', '');

    expect($resolver->isConfigured())->toBeTrue()
        ->and($resolver->apiKey())->toBe('fake-key-settings-4444')
        ->and($resolver->model())->toBe('gemini-2.5-flash-lite');

    // Remove the key
    $ai
        ->call('remove')
        ->assertHasNoErrors()
        ->assertDispatched('ai-settings-updated');

    expect($resolver->isConfigured())->toBeFalse()
        ->and($resolver->origin())->toBeNull()
        ->and($resolver->apiKey())->toBeNull();

    // Save again after removal
    $ai
        ->set('apiKey', 'fake-key-settings-5555')
        ->set('model', 'gemini-2.5-pro')
        ->call('save')
        ->assertHasNoErrors()
        ->assertDispatched('ai-settings-updated')
        ->assertSet('apiKey', '')
        ->assertSee('5555')
        ->assertDontSee('fake-key-settings-5555');

    expect($resolver->isConfigured())->toBeTrue()
        ->and($resolver->origin())->toBe('settings')
        ->and($resolver->apiKey())->toBe('fake-key-settings-5555')
        ->and($resolver->model())->toBe('gemini-2.5-pro');

    Http::assertNothingSent();
});

it('saves only a model when the key lives in .env, uses the .env key with that model, and returns to default when cleared', function () {
    config([
        'prism.providers.gemini.api_key' => 'fake-key-env-only-1234',
        'tagging.model' => 'gemini-2.5-flash-lite',
    ]);

    $owner = User::factory()->create(['email' => 'owner@example.com', 'preferences' => []]);
    allowCeUser($owner);
    $this->actingAs($owner);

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

    $resolver = app(AiSettings::class);
    $ai = Livewire::test(AiSettingsComponent::class);

    // Save custom model without typing an API key
    $ai
        ->set('apiKey', '')
        ->set('model', 'gemini-2.5-flash')
        ->call('save')
        ->assertHasNoErrors()
        ->assertDispatched('ai-settings-updated')
        ->assertSet('apiKey', '');

    expect($resolver->isConfigured())->toBeTrue()
        ->and($resolver->origin())->toBe('env')
        ->and($resolver->apiKey())->toBe('fake-key-env-only-1234')
        ->and($resolver->model())->toBe('gemini-2.5-flash');

    $input = new ClassificationInput(
        name: 'Design Weekly',
        domain: 'designweekly.example.com',
        kind: 'newsletter',
        description: 'Weekly design commentary.',
    );

    $firstResult = app(GeminiSourceClassifier::class)->classify($input);
    expect($firstResult->isFailure())->toBeFalse();

    Http::assertSent(function (Request $request): bool {
        return $request->header('x-goog-api-key') === ['fake-key-env-only-1234']
            && str_contains($request->url(), 'models/gemini-2.5-flash:generateContent');
    });

    // Clear the model; falls back to the default config model while still using the .env key
    $ai
        ->set('apiKey', '')
        ->set('model', '')
        ->call('save')
        ->assertHasNoErrors()
        ->assertDispatched('ai-settings-updated')
        ->assertSet('apiKey', '');

    expect($resolver->origin())->toBe('env')
        ->and($resolver->apiKey())->toBe('fake-key-env-only-1234')
        ->and($resolver->model())->toBe('gemini-2.5-flash-lite');

    $secondResult = app(GeminiSourceClassifier::class)->classify($input);
    expect($secondResult->isFailure())->toBeFalse();

    Http::assertSent(function (Request $request): bool {
        return $request->header('x-goog-api-key') === ['fake-key-env-only-1234']
            && str_contains($request->url(), 'models/gemini-2.5-flash-lite:generateContent');
    });
});

it('lets the owner paste a key, test it, save without pasting again, and classify with that key', function () {
    config([
        'prism.providers.gemini.api_key' => '',
        'tagging.model' => 'gemini-2.5-flash-lite',
    ]);

    $owner = User::factory()->create(['email' => 'owner@example.com', 'preferences' => []]);
    allowCeUser($owner);
    $this->actingAs($owner);

    Http::fake([
        'https://generativelanguage.googleapis.com/*' => Http::response([
            'candidates' => [
                [
                    'content' => [
                        'parts' => [
                            ['text' => json_encode(['topic' => 'technology', 'purpose' => 'publication'], JSON_THROW_ON_ERROR)],
                        ],
                    ],
                    'finishReason' => 'STOP',
                ],
            ],
            'modelVersion' => 'gemini-test',
            'usageMetadata' => ['promptTokenCount' => 10, 'candidatesTokenCount' => 5],
        ], 200),
    ]);

    $pastedKey = 'fake-key-paste-test-save-8888';

    // 1. Paste and test: key stays in the field and is not persisted yet
    $ai = Livewire::test(AiSettingsComponent::class)
        ->set('apiKey', $pastedKey)
        ->call('testConnection')
        ->assertHasNoErrors()
        ->assertSee('Connection succeeded.')
        ->assertSet('apiKey', $pastedKey);

    expect(AiSetting::where('provider', 'gemini')->exists())->toBeFalse();
    Http::assertSentCount(1);

    // 2. Save without pasting again: key is stored and then cleared from the field
    $ai
        ->call('save')
        ->assertHasNoErrors()
        ->assertDispatched('ai-settings-updated')
        ->assertSet('apiKey', '')
        ->assertSee('8888')
        ->assertDontSee($pastedKey);

    $resolver = app(AiSettings::class);
    expect($resolver->isConfigured())->toBeTrue()
        ->and($resolver->origin())->toBe('settings')
        ->and($resolver->apiKey())->toBe($pastedKey);

    // 3. Classify uses the newly saved key
    $result = app(GeminiSourceClassifier::class)->classify(new ClassificationInput(
        name: 'Tech Digest',
        domain: 'techdigest.example.com',
        kind: 'newsletter',
        description: 'Weekly engineering news.',
    ));

    expect($result->isFailure())->toBeFalse();
    Http::assertSentCount(2);
    Http::assertSent(function (Request $request) use ($pastedKey): bool {
        return $request->header('x-goog-api-key') === [$pastedKey];
    });
});
