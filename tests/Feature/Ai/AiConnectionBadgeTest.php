<?php

declare(strict_types=1);

use App\Enums\AiConnectionProblem;
use App\Enums\AiProvider;
use App\Livewire\Settings\AiSettings as AiSettingsComponent;
use App\Models\User;
use App\Services\Ai\AiConnectionHealth;
use App\Services\Ai\AiSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

uses(RefreshDatabase::class);

it('shows the state of the connection in use at every step', function () {
    Http::preventStrayRequests();
    config([
        'prism.providers.gemini.api_key' => '',
        'services.source_classifier' => 'gemini',
    ]);

    $accept = false;
    Http::fake(['https://generativelanguage.googleapis.com/*' => function () use (&$accept) {
        return $accept
            ? Http::response([
                'candidates' => [[
                    'content' => ['parts' => [['text' => '{"topic":"design","purpose":"publication"}']]],
                    'finishReason' => 'STOP',
                ]],
                'modelVersion' => 'gemini-test',
                'usageMetadata' => ['promptTokenCount' => 10, 'candidatesTokenCount' => 5],
            ])
            : Http::response(['error' => ['code' => 403, 'message' => 'rejected', 'status' => 'PERMISSION_DENIED']], 403);
    }]);

    $owner = User::factory()->create();
    allowCeUser($owner);
    $this->actingAs($owner);

    $page = Livewire::test(AiSettingsComponent::class)->assertSee('Not connected');

    // A rejected key: the reason stays on the row, also after coming back to the page.
    $page->set('apiKey', 'fake-rejected-key-1111')->call('save')
        ->assertSee('Connection failed')
        ->assertDontSee('Not connected');
    Livewire::test(AiSettingsComponent::class)
        ->assertSee('Connection failed')
        ->assertSee('API key was rejected.');

    // A working key.
    $accept = true;
    $page->set('apiKey', 'fake-working-key-2222')->call('save')
        ->assertSeeHtml('Connected')
        ->assertDontSee('Connection failed')
        ->assertDontSee('API key was rejected.');

    // Looking at another provider shows no badge; coming back does.
    $page->set('provider', AiProvider::Ollama->value)
        ->assertDontSee('Connected')
        ->assertSee('Active: ');
    $page->set('provider', AiProvider::Gemini->value)->assertSee('Connected');

    // The key stops working while jobs run: the next visit says so.
    app(AiConnectionHealth::class)->record(app(AiSettings::class)->resolve(), AiConnectionProblem::KeyRejected);
    Livewire::test(AiSettingsComponent::class)->assertSee('Connection failed');

    // A key that was saved but not tested yet.
    app(AiSettings::class)->save(AiProvider::Gemini, 'fake-untested-key-3333', null, null);
    Livewire::test(AiSettingsComponent::class)->assertSee('Not tested');

    $page->call('remove')->assertSee('Not connected');
});

it('says once that the credit has run out, stops the jobs, and recovers after a new test', function () {
    Http::preventStrayRequests();
    config([
        'prism.providers.gemini.api_key' => 'fake-env-key-4444',
        'services.source_classifier' => 'gemini',
    ]);

    $hasCredit = false;
    Http::fake(['https://generativelanguage.googleapis.com/*' => function () use (&$hasCredit) {
        return $hasCredit
            ? Http::response([
                'candidates' => [[
                    'content' => ['parts' => [['text' => '{"topic":"design","purpose":"publication"}']]],
                    'finishReason' => 'STOP',
                ]],
                'modelVersion' => 'gemini-test',
                'usageMetadata' => ['promptTokenCount' => 10, 'candidatesTokenCount' => 5],
            ])
            : Http::response(['error' => ['code' => 402, 'message' => 'credits are depleted', 'status' => 'RESOURCE_EXHAUSTED']], 402);
    }]);

    $owner = User::factory()->create();
    allowCeUser($owner);
    $this->actingAs($owner);

    $page = Livewire::test(AiSettingsComponent::class)->call('testConnection')->assertSee('Connection failed');

    expect(substr_count(strip_tags($page->html()), 'credit has run out'))->toBe(1)
        ->and(app(AiConnectionHealth::class)->blocksJobs())->toBeTrue();

    $hasCredit = true;
    $page->call('testConnection')->assertSee('Connected')->assertDontSee('credit has run out');

    expect(app(AiConnectionHealth::class)->blocksJobs())->toBeFalse();
});
