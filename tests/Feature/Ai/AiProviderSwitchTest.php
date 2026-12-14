<?php

declare(strict_types=1);

use App\Enums\AiConnectionProblem;
use App\Enums\AiProvider;
use App\Jobs\BackfillSourceClassificationJob;
use App\Livewire\Settings\AiSettings as AiSettingsComponent;
use App\Models\User;
use App\Services\Ai\AiConnectionHealth;
use App\Services\Ai\AiSettings;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;

beforeEach(function () {
    Http::preventStrayRequests();
    Queue::fake();
    config(['prism.providers.gemini.api_key' => '', 'services.source_classifier' => 'gemini']);

    $this->geminiWorks = true;
    $answer = '{"topic":"design","purpose":"publication"}';
    Http::fake([
        'https://generativelanguage.googleapis.com/*' => fn () => $this->geminiWorks
            ? Http::response([
                'candidates' => [['content' => ['parts' => [['text' => $answer]]], 'finishReason' => 'STOP']],
                'modelVersion' => 'gemini-test',
                'usageMetadata' => ['promptTokenCount' => 10, 'candidatesTokenCount' => 5],
            ])
            : Http::response(['error' => ['code' => 403, 'message' => 'rejected', 'status' => 'PERMISSION_DENIED']], 403),
        'http://good.test:11434/*' => Http::response([
            'model' => 'llama3.2:3b',
            'message' => ['role' => 'assistant', 'content' => $answer],
            'done' => true, 'done_reason' => 'stop', 'prompt_eval_count' => 10, 'eval_count' => 5,
        ]),
        'http://wrong.test:11434/*' => fn () => throw new Illuminate\Http\Client\ConnectionException('refused'),
    ]);

    $this->owner = User::factory()->create(['preferences' => []]);
    allowCeUser($this->owner);
    $this->actingAs($this->owner);

    $this->active = fn () => app(AiSettings::class)->activeProvider();
    $this->menuMarked = function (): bool {
        $html = Blade::render('@include("components.viewer.partials._settings-aside")');
        expect($html)->toContain('ai-attention-changed');

        return str_contains($html, 'needed: true');
    };
});

it('keeps the working provider until the new one passes its test, in both directions', function () {
    $page = Livewire::test(AiSettingsComponent::class)
        ->set('apiKey', 'fake-working-key-1111')->call('save')
        ->assertSee('Connection succeeded.')
        ->assertDispatched('ai-attention-changed', needed: false);

    // Wrong address: the values are kept, Gemini stays in use and healthy.
    $page->set('provider', 'ollama')->set('url', 'http://wrong.test:11434')->set('model', 'llama3.2:3b')->call('save')
        ->assertSee('AI settings saved, but: Could not reach Ollama. Google Gemini stays in use.')
        ->assertSee('Active: Google Gemini')
        ->assertSet('url', 'http://wrong.test:11434')
        ->assertDispatched('ai-attention-changed', needed: false);
    expect(($this->active)())->toBe(AiProvider::Gemini)
        ->and(app(AiConnectionHealth::class)->blocksJobs())->toBeFalse()
        ->and(($this->menuMarked)())->toBeFalse();

    // A fresh visit opens on the provider in use and still knows the typed address.
    $page = Livewire::test(AiSettingsComponent::class)->assertSet('provider', 'gemini')->assertSee('Connected')
        ->set('provider', 'ollama')->assertSet('url', 'http://wrong.test:11434');

    // Corrected address: the switch completes.
    $page->set('url', 'http://good.test:11434')->call('save')->assertSee('Connection succeeded.')->assertSee('Connected');
    expect(($this->active)())->toBe(AiProvider::Ollama);

    // Going back with a key that stopped working leaves Ollama in use.
    $this->geminiWorks = false;
    $page->set('provider', 'gemini')->call('save')->assertSee('Ollama stays in use.');
    expect(($this->active)())->toBe(AiProvider::Ollama);

    $this->geminiWorks = true;
    $page->call('save')->assertSee('Connection succeeded.');
    expect(($this->active)())->toBe(AiProvider::Gemini)
        ->and(app(AiSettings::class)->resolve()->apiKey)->toBe('fake-working-key-1111');
});

it('queues waiting sources only once the switch has really happened', function () {
    app(AiSettings::class)->save(AiProvider::Gemini, 'fake-working-key-1111', null, null);
    $this->owner->forceFill(['preferences' => ['auto_tagging' => true, 'auto_tagging_provider' => 'ollama']])->save();
    expect($this->owner->fresh()->acceptsAiProvider(AiProvider::Ollama))->toBeTrue();

    $page = Livewire::test(AiSettingsComponent::class)->set('provider', 'ollama')
        ->set('url', 'http://wrong.test:11434')->set('model', 'llama3.2:3b')->call('save');
    Queue::assertNotPushed(BackfillSourceClassificationJob::class);

    $page->set('url', 'http://good.test:11434')->call('save');
    Queue::assertPushed(BackfillSourceClassificationJob::class, 1);
});

it('switches right away when the current connection is missing or broken', function (bool $hadGemini) {
    if ($hadGemini) {
        app(AiSettings::class)->save(AiProvider::Gemini, 'fake-broken-key-2222', null, null);
        app(AiConnectionHealth::class)->record(app(AiSettings::class)->resolve(), AiConnectionProblem::KeyRejected);
    }

    Livewire::test(AiSettingsComponent::class)->set('provider', 'ollama')
        ->set('url', 'http://wrong.test:11434')->set('model', 'llama3.2:3b')->call('save')
        ->assertSee('Could not reach Ollama.')->assertDontSee('stays in use');

    expect(($this->active)())->toBe(AiProvider::Ollama);
})->with(['nothing set up' => false, 'broken Gemini' => true]);

it('does not switch untested when the test limit is reached', function () {
    app(AiSettings::class)->save(AiProvider::Gemini, 'fake-working-key-1111', null, null);
    $page = Livewire::test(AiSettingsComponent::class);
    foreach (range(1, 5) as $ignored) {
        $page->call('testConnection');
    }

    $page->set('provider', 'ollama')->set('url', 'http://good.test:11434')->set('model', 'llama3.2:3b')->call('save')
        ->assertSee('Google Gemini stays in use for now; save again in a minute to switch.');
    expect(($this->active)())->toBe(AiProvider::Gemini);

    $this->travel(2)->minutes();
    $page->call('save')->assertSee('Connection succeeded.');
    expect(($this->active)())->toBe(AiProvider::Ollama);
});

it('marks AI in the settings menu only while a connection that was set up is broken', function () {
    expect(($this->menuMarked)())->toBeFalse();

    $page = Livewire::test(AiSettingsComponent::class);
    $this->geminiWorks = false;
    $page->set('apiKey', 'fake-rejected-key-3333')->call('save')->assertDispatched('ai-attention-changed', needed: true);
    expect(($this->menuMarked)())->toBeTrue();

    $this->geminiWorks = true;
    $page->call('testConnection')->assertDispatched('ai-attention-changed', needed: false);
    expect(($this->menuMarked)())->toBeFalse();

    app(AiConnectionHealth::class)->record(app(AiSettings::class)->resolve(), AiConnectionProblem::OutOfCredit);
    expect(($this->menuMarked)())->toBeTrue();

    $page->call('remove')->assertDispatched('ai-attention-changed', needed: false);
    expect(($this->menuMarked)())->toBeFalse();
});
