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

function inUseBadgeHtml(string $html): ?string
{
    if (preg_match('/<[^>]*data-flux-badge[^>]*>[^<]*In use[^<]*<\/[^>]+>/s', $html, $matches) === 1) {
        return $matches[0];
    }

    return null;
}

it('shows the state of the connection in use at every step', function () {
    Http::preventStrayRequests();
    config([
        'prism.providers.gemini.api_key' => '',
        'services.source_classifier' => 'gemini',
    ]);

    $accept = false;
    Http::fake([
        'https://generativelanguage.googleapis.com/*' => function () use (&$accept) {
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
        },
        'http://ollama.local:11434/*' => Http::response([
            'model' => 'llama3.2:3b',
            'message' => ['role' => 'assistant', 'content' => '{"topic":"design","purpose":"publication"}'],
            'done' => true,
            'done_reason' => 'stop',
            'prompt_eval_count' => 10,
            'eval_count' => 5,
        ]),
    ]);

    $owner = User::factory()->create();
    allowCeUser($owner);
    $this->actingAs($owner);

    // Nothing set up: no In use badge, shows Connect and first-visit prompt.
    $page = Livewire::test(AiSettingsComponent::class)
        ->assertDontSee('In use')
        ->assertSee('Connect')
        ->assertSee('Connect a provider to describe your sources by topic and kind. You only need one.');

    // A rejected key during Connect: nothing is stored, still no In use badge.
    $page->call('connect', 'gemini', 'fake-rejected-key-1111', null, null)
        ->assertHasErrors(['apiKey'])
        ->assertDontSee('In use');
    expect(app(AiSettings::class)->isConfigured())->toBeFalse();

    // A working key: Gemini is stored and gets the emerald In use badge.
    $accept = true;
    $page->call('connect', 'gemini', 'fake-working-key-2222', null, null)
        ->assertHasNoErrors()
        ->assertSee('In use')
        ->assertDontSee('API key was rejected.');
    expect(inUseBadgeHtml($page->html()))->not->toBeNull()->toContain('emerald');

    // Connecting a second provider leaves Gemini in use with a single In use badge.
    $page->call('connect', 'ollama', null, 'http://ollama.local:11434', 'llama3.2:3b')
        ->assertHasNoErrors()
        ->assertSee('Use');
    expect(substr_count(strip_tags($page->html()), 'In use'))->toBe(1)
        ->and(app(AiSettings::class)->activeProvider())->toBe(AiProvider::Gemini);

    // The key stops working while jobs run: the next visit shows a red In use badge and the reason.
    app(AiConnectionHealth::class)->record(app(AiSettings::class)->resolve(), AiConnectionProblem::KeyRejected);
    $failedPage = Livewire::test(AiSettingsComponent::class)
        ->assertSee('In use')
        ->assertSee('API key was rejected.');
    expect(inUseBadgeHtml($failedPage->html()))->not->toBeNull()->toContain('red');

    // A key that was saved but not tested yet shows a zinc In use badge and "Not tested yet."
    app(AiSettings::class)->save(AiProvider::Gemini, 'fake-untested-key-3333', null, null);
    $untestedPage = Livewire::test(AiSettingsComponent::class)
        ->assertSee('In use')
        ->assertSee('Not tested yet.');
    expect(inUseBadgeHtml($untestedPage->html()))->not->toBeNull()->toContain('zinc');

    // Disconnecting removes the In use badge.
    $page->call('disconnect', 'gemini')
        ->assertHasNoErrors()
        ->assertDontSee('In use')
        ->assertSee('No provider is in use, so new sources are not described.');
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

    $page = Livewire::test(AiSettingsComponent::class)
        ->call('testConnection', 'gemini')
        ->assertSee('In use');

    expect(inUseBadgeHtml($page->html()))->not->toBeNull()->toContain('red')
        ->and(substr_count(strip_tags($page->html()), 'credit has run out'))->toBe(1)
        ->and(app(AiConnectionHealth::class)->blocksJobs())->toBeTrue();

    $hasCredit = true;
    $page->call('testConnection', 'gemini')
        ->assertSee('In use')
        ->assertDontSee('credit has run out');

    expect(inUseBadgeHtml($page->html()))->not->toBeNull()->toContain('emerald')
        ->and(app(AiConnectionHealth::class)->blocksJobs())->toBeFalse();
});
