<?php

declare(strict_types=1);

use App\Enums\AiConnectionProblem;
use App\Enums\AiProvider;
use App\Jobs\BackfillSourceClassificationJob;
use App\Livewire\Settings\AiSettings as AiSettingsComponent;
use App\Models\AiSetting;
use App\Models\User;
use App\Services\Ai\AiConnectionHealth;
use App\Services\Ai\AiSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    Http::preventStrayRequests();
    Queue::fake();
    config(['prism.providers.gemini.api_key' => '', 'services.source_classifier' => 'gemini']);

    $this->geminiWorks = true;
    $this->ollamaWorks = true;
    $answer = '{"topic":"design","purpose":"publication"}';
    Http::fake([
        'https://generativelanguage.googleapis.com/*' => fn () => $this->geminiWorks
            ? Http::response([
                'candidates' => [['content' => ['parts' => [['text' => $answer]]], 'finishReason' => 'STOP']],
                'modelVersion' => 'gemini-test',
                'usageMetadata' => ['promptTokenCount' => 10, 'candidatesTokenCount' => 5],
            ])
            : Http::response(['error' => ['code' => 403, 'message' => 'rejected', 'status' => 'PERMISSION_DENIED']], 403),
        'http://good.test:11434/*' => fn () => $this->ollamaWorks
            ? Http::response([
                'model' => 'llama3.2:3b',
                'message' => ['role' => 'assistant', 'content' => $answer],
                'done' => true, 'done_reason' => 'stop', 'prompt_eval_count' => 10, 'eval_count' => 5,
            ])
            : throw new ConnectionException('refused'),
        'http://wrong.test:11434/*' => fn () => throw new ConnectionException('refused'),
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
        ->call('connect', 'gemini', 'fake-working-key-1111', null, null)
        ->assertHasNoErrors()
        ->assertSee('In use')
        ->assertDispatched('ai-attention-changed', needed: false);

    // Wrong address on connect: nothing is stored, Gemini stays in use and healthy.
    $page->call('connect', 'ollama', null, 'http://wrong.test:11434', 'llama3.2:3b')
        ->assertHasErrors(['url'])
        ->assertSee('Could not reach Ollama.');
    expect(($this->active)())->toBe(AiProvider::Gemini)
        ->and(AiSetting::where('provider', 'ollama')->exists())->toBeFalse()
        ->and(app(AiConnectionHealth::class)->blocksJobs())->toBeFalse()
        ->and(($this->menuMarked)())->toBeFalse();

    // Connecting Ollama with a working address stores it, but Gemini stays in use until Use.
    $page->call('connect', 'ollama', null, 'http://good.test:11434', 'llama3.2:3b')
        ->assertHasNoErrors();
    expect(($this->active)())->toBe(AiProvider::Gemini)
        ->and(app(AiSettings::class)->resolve(AiProvider::Ollama)->isConfigured())->toBeTrue();

    // Switching to Ollama completes when Ollama passes its test.
    $page->call('useProvider', 'ollama')
        ->assertHasNoErrors()
        ->assertDispatched('ai-settings-updated');
    expect(($this->active)())->toBe(AiProvider::Ollama);

    // Going back to Gemini when its key stopped working leaves Ollama in use.
    $this->geminiWorks = false;
    $page->call('useProvider', 'gemini')
        ->assertHasNoErrors()
        ->assertSet('results.gemini.ok', false)
        ->assertSee('Ollama stays in use.');
    expect(($this->active)())->toBe(AiProvider::Ollama);

    // Once Gemini works again (after the 1-minute shared test window), switching back succeeds and preserves the stored key.
    $this->travel(2)->minutes();
    $this->geminiWorks = true;
    $page->call('useProvider', 'gemini')
        ->assertHasNoErrors()
        ->assertDispatched('ai-settings-updated');
    expect(($this->active)())->toBe(AiProvider::Gemini)
        ->and(app(AiSettings::class)->resolve()->apiKey)->toBe('fake-working-key-1111');
});

it('queues waiting sources only once the switch has really happened', function () {
    app(AiSettings::class)->save(AiProvider::Gemini, 'fake-working-key-1111', null, null);
    app(AiSettings::class)->save(AiProvider::Ollama, null, 'http://good.test:11434', 'llama3.2:3b', activate: false);
    $this->owner->forceFill(['preferences' => ['auto_tagging' => true, 'auto_tagging_provider' => 'ollama']])->save();
    expect($this->owner->fresh()->acceptsAiProvider(AiProvider::Ollama))->toBeTrue();

    $this->ollamaWorks = false;
    $page = Livewire::test(AiSettingsComponent::class)
        ->call('useProvider', 'ollama')
        ->assertHasNoErrors()
        ->assertSet('results.ollama.ok', false);
    Queue::assertNotPushed(BackfillSourceClassificationJob::class);

    $this->ollamaWorks = true;
    $page->call('useProvider', 'ollama')
        ->assertHasNoErrors();
    Queue::assertPushed(BackfillSourceClassificationJob::class, 1);
});

it('never stores or switches to a failing provider even when no usable connection is in use', function (bool $hadBrokenGemini) {
    if ($hadBrokenGemini) {
        app(AiSettings::class)->save(AiProvider::Gemini, 'fake-broken-key-2222', null, null);
        app(AiConnectionHealth::class)->record(app(AiSettings::class)->resolve(), AiConnectionProblem::KeyRejected);
    }

    Livewire::test(AiSettingsComponent::class)
        ->call('connect', 'ollama', null, 'http://wrong.test:11434', 'llama3.2:3b')
        ->assertHasErrors(['url'])
        ->assertSee('Could not reach Ollama.');

    expect(AiSetting::where('provider', 'ollama')->exists())->toBeFalse()
        ->and(($this->active)())->toBe(AiProvider::Gemini);
})->with(['nothing set up' => false, 'broken Gemini' => true]);

it('does not switch untested when the test limit is reached', function () {
    app(AiSettings::class)->save(AiProvider::Gemini, 'fake-working-key-1111', null, null);
    app(AiSettings::class)->save(AiProvider::Ollama, null, 'http://good.test:11434', 'llama3.2:3b', activate: false);

    $page = Livewire::test(AiSettingsComponent::class);
    foreach (range(1, 5) as $ignored) {
        $page->call('testConnection', 'gemini');
    }

    $page->call('useProvider', 'ollama')
        ->assertHasNoErrors()
        ->assertSet('results.ollama.ok', false);
    expect(($this->active)())->toBe(AiProvider::Gemini);

    $this->travel(2)->minutes();
    $page->call('useProvider', 'ollama')
        ->assertHasNoErrors();
    expect(($this->active)())->toBe(AiProvider::Ollama);
});

it('marks AI in the settings menu only while a connection that was set up is broken', function () {
    expect(($this->menuMarked)())->toBeFalse();

    $page = Livewire::test(AiSettingsComponent::class)
        ->call('connect', 'gemini', 'fake-working-key-3333', null, null)
        ->assertHasNoErrors()
        ->assertDispatched('ai-attention-changed', needed: false);
    expect(($this->menuMarked)())->toBeFalse();

    $this->geminiWorks = false;
    $page->call('testConnection', 'gemini')
        ->assertDispatched('ai-attention-changed', needed: true);
    expect(($this->menuMarked)())->toBeTrue();

    $this->geminiWorks = true;
    $page->call('testConnection', 'gemini')
        ->assertDispatched('ai-attention-changed', needed: false);
    expect(($this->menuMarked)())->toBeFalse();

    app(AiConnectionHealth::class)->record(app(AiSettings::class)->resolve(), AiConnectionProblem::OutOfCredit);
    expect(($this->menuMarked)())->toBeTrue();

    $page->call('disconnect', 'gemini')
        ->assertDispatched('ai-attention-changed', needed: false);
    expect(($this->menuMarked)())->toBeFalse();
});
