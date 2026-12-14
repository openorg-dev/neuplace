<?php

declare(strict_types=1);

use App\Enums\AiConnectionProblem;
use App\Enums\AiConnectionStatus;
use App\Enums\AiProvider;
use App\Jobs\BackfillSourceClassificationJob;
use App\Jobs\ClassifySourceJob;
use App\Livewire\Settings\AiSettings as AiSettingsComponent;
use App\Livewire\Settings\SourceSettings;
use App\Models\AiSetting;
use App\Models\Source;
use App\Models\User;
use App\Models\UserSourceSetting;
use App\Services\Ai\AiConnectionHealth;
use App\Services\Ai\AiSettings;
use App\Services\Tagging\NewsletterPlatformPage;
use Illuminate\Bus\UniqueLock;
use Illuminate\Contracts\Cache\Repository as CacheRepository;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Livewire\Livewire;

uses(RefreshDatabase::class);

function redesignGeminiOk(string $topic = 'design', string $purpose = 'publication'): array
{
    return [
        'candidates' => [[
            'content' => ['parts' => [['text' => json_encode(['topic' => $topic, 'purpose' => $purpose], JSON_THROW_ON_ERROR)]]],
            'finishReason' => 'STOP',
        ]],
        'modelVersion' => 'gemini-test',
        'usageMetadata' => ['promptTokenCount' => 10, 'candidatesTokenCount' => 5],
    ];
}

function redesignOllamaOk(string $topic = 'design', string $purpose = 'publication', string $model = 'llama3.2:3b'): array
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

function redesignInUseBadge(string $html): ?string
{
    if (preg_match('/<[^>]*data-flux-badge[^>]*>[^<]*In use[^<]*<\/[^>]+>/s', $html, $matches) === 1) {
        return $matches[0];
    }

    return null;
}

function redesignMenuMarked(): bool
{
    $html = Blade::render('@include("components.viewer.partials._settings-aside")');

    return str_contains($html, 'needed: true');
}

function redesignPlatformPage(): NewsletterPlatformPage
{
    return new class extends NewsletterPlatformPage
    {
        public function fetchDescription(string $senderEmail): ?string
        {
            return null;
        }
    };
}

beforeEach(function () {
    Http::preventStrayRequests();
    config([
        'prism.providers.gemini.api_key' => '',
        'tagging.model' => 'gemini-2.5-flash-lite',
        'services.source_classifier' => 'gemini',
    ]);
});

// Journey 1: First use
it('lists Ollama before Google Gemini', function () {
    $owner = User::factory()->create(['email' => 'owner@example.com', 'preferences' => []]);
    allowCeUser($owner);
    $this->actingAs($owner);

    Livewire::test(AiSettingsComponent::class)
        ->assertSeeInOrder(['Models on your own server.', "Google's models, with your API key."]);
});

it('journey 1: handles first use from empty state through failed connect, successful connect, and reload', function () {
    $owner = User::factory()->create(['email' => 'owner@example.com', 'preferences' => []]);
    allowCeUser($owner);
    $this->actingAs($owner);

    $accept = false;
    Http::fake([
        'https://generativelanguage.googleapis.com/*' => function () use (&$accept) {
            return $accept
                ? Http::response(redesignGeminiOk(), 200)
                : Http::response(['error' => ['code' => 403, 'message' => 'Rejected', 'status' => 'PERMISSION_DENIED']], 403);
        },
    ]);

    $aiSettings = app(AiSettings::class);
    $health = app(AiConnectionHealth::class);

    // Initial empty state: first-visit prompt, both providers listed with Connect, no footer note or Learn more link, no In use badge
    $page = Livewire::test(AiSettingsComponent::class)
        ->assertOk()
        ->assertSee('Google Gemini')
        ->assertSee('Ollama')
        ->assertSee('Connect a provider to describe your sources by topic and kind. You only need one.')
        ->assertSee('https://aistudio.google.com/apikey')
        ->assertDontSee('Used to describe sources by topic and kind.')
        ->assertDontSee('https://neuplace.app/docs/auto-tagging/')
        ->assertDontSee('Learn more')
        ->assertDontSee('In use');

    expect($aiSettings->isConfigured())->toBeFalse()
        ->and(AiSetting::count())->toBe(0);

    // Connect Gemini with a wrong key: error on apiKey, nothing stored, key absent from HTML and snapshot
    $badKey = 'fake-journey1-bad-0000';
    $page->call('connect', 'gemini', $badKey, null, null)
        ->assertHasErrors(['apiKey'])
        ->assertSee('API key was rejected.')
        ->assertDontSee('In use')
        ->assertDontSee($badKey);

    expect(json_encode($page->snapshot))->not->toContain($badKey)
        ->and(AiSetting::count())->toBe(0)
        ->and($aiSettings->isConfigured())->toBeFalse();

    // Connect Gemini with a correct key: stored, becomes in use (emerald badge), footer note + Learn more link shown, key absent
    $accept = true;
    $goodKey = 'fake-journey1-good-1111';
    $page->call('connect', 'gemini', $goodKey, null, null)
        ->assertHasNoErrors()
        ->assertDispatched('ai-settings-updated')
        ->assertSee('In use')
        ->assertSee('gemini-2.5-flash-lite')
        ->assertSee('Used to describe sources by topic and kind.')
        ->assertSee('Learn more')
        ->assertSee('https://neuplace.app/docs/auto-tagging/')
        ->assertDontSee('Connect a provider to describe your sources by topic and kind. You only need one.')
        ->assertDontSee($goodKey);

    expect(redesignInUseBadge($page->html()))->not->toBeNull()->toContain('emerald')
        ->and(json_encode($page->snapshot))->not->toContain($goodKey)
        ->and($aiSettings->activeProvider())->toBe(AiProvider::Gemini)
        ->and($aiSettings->resolve()->apiKey)->toBe($goodKey)
        ->and($health->status(AiProvider::Gemini))->toBe(AiConnectionStatus::Healthy);

    // Reload: still in use with emerald badge, model and Learn more link visible, key absent
    $reloaded = Livewire::test(AiSettingsComponent::class)
        ->assertOk()
        ->assertSee('In use')
        ->assertSee('gemini-2.5-flash-lite')
        ->assertSee('Used to describe sources by topic and kind.')
        ->assertSee('Learn more')
        ->assertSee('https://neuplace.app/docs/auto-tagging/')
        ->assertDontSee($goodKey);

    expect(redesignInUseBadge($reloaded->html()))->not->toBeNull()->toContain('emerald')
        ->and(json_encode($reloaded->snapshot))->not->toContain($goodKey);
});

// Journey 2: Second provider
it('journey 2: connects a second provider without taking over, then switches to it and switches back', function () {
    $owner = User::factory()->create(['email' => 'owner@example.com', 'preferences' => []]);
    allowCeUser($owner);
    $this->actingAs($owner);

    Http::fake([
        'https://generativelanguage.googleapis.com/*' => Http::response(redesignGeminiOk(), 200),
        'http://ollama.local:11434/*' => Http::response(redesignOllamaOk(), 200),
    ]);

    $aiSettings = app(AiSettings::class);

    // Connect Gemini first -> becomes in use
    $page = Livewire::test(AiSettingsComponent::class)
        ->call('connect', 'gemini', 'fake-journey2-gem-1111', null, null)
        ->assertHasNoErrors()
        ->assertSee('In use');

    expect($aiSettings->activeProvider())->toBe(AiProvider::Gemini);

    // Connect Ollama -> stored, Gemini stays in use, Ollama shows Use
    $page->call('connect', 'ollama', null, 'http://ollama.local:11434', 'llama3.2:3b')
        ->assertHasNoErrors()
        ->assertSee('llama3.2:3b')
        ->assertSee('Use');

    expect($aiSettings->activeProvider())->toBe(AiProvider::Gemini)
        ->and($aiSettings->resolve(AiProvider::Ollama)->isConfigured())->toBeTrue()
        ->and(substr_count(strip_tags($page->html()), 'In use'))->toBe(1);

    // Use Ollama -> badge moves to Ollama
    $page->call('useProvider', 'ollama')
        ->assertHasNoErrors()
        ->assertDispatched('ai-settings-updated')
        ->assertSee('In use');

    expect($aiSettings->activeProvider())->toBe(AiProvider::Ollama)
        ->and(redesignInUseBadge($page->html()))->not->toBeNull()->toContain('emerald')
        ->and(substr_count(strip_tags($page->html()), 'In use'))->toBe(1);

    // Switch back to Gemini -> badge moves back to Gemini
    $page->call('useProvider', 'gemini')
        ->assertHasNoErrors()
        ->assertDispatched('ai-settings-updated')
        ->assertSee('In use');

    expect($aiSettings->activeProvider())->toBe(AiProvider::Gemini)
        ->and(redesignInUseBadge($page->html()))->not->toBeNull()->toContain('emerald');
});

// Journey 3: Failed switch
it('journey 3: keeps the current provider in use and its jobs running when switching to a down provider fails, then switches once it recovers', function () {
    Bus::fake([BackfillSourceClassificationJob::class, ClassifySourceJob::class]);

    $owner = User::factory()->create([
        'email' => 'owner@example.com',
        'preferences' => ['auto_tagging' => true, 'auto_tagging_provider' => 'gemini'],
    ]);
    allowCeUser($owner);
    $this->actingAs($owner);

    $ollamaUp = false;
    Http::fake([
        'https://generativelanguage.googleapis.com/*' => Http::response(redesignGeminiOk('science', 'institution'), 200),
        'http://ollama.local:11434/*' => function () use (&$ollamaUp) {
            return $ollamaUp
                ? Http::response(redesignOllamaOk(), 200)
                : throw new ConnectionException('refused');
        },
    ]);

    $aiSettings = app(AiSettings::class);
    $health = app(AiConnectionHealth::class);

    $aiSettings->save(AiProvider::Gemini, 'fake-journey3-gem-1111', null, 'gemini-2.5-flash-lite');
    $health->record($aiSettings->resolve(AiProvider::Gemini), null);
    $aiSettings->save(AiProvider::Ollama, null, 'http://ollama.local:11434', 'llama3.2:3b', activate: false);

    // Try to use Ollama while it is down: reason shows, Gemini stays in use
    $page = Livewire::test(AiSettingsComponent::class)
        ->call('useProvider', 'ollama')
        ->assertHasNoErrors()
        ->assertSet('results.ollama.ok', false)
        ->assertSee('Could not reach Ollama. Google Gemini stays in use.');

    expect($aiSettings->activeProvider())->toBe(AiProvider::Gemini)
        ->and($health->status(AiProvider::Gemini))->toBe(AiConnectionStatus::Healthy)
        ->and($health->status(AiProvider::Ollama))->toBe(AiConnectionStatus::Failed)
        ->and($health->blocksJobs())->toBeFalse();

    // Gemini jobs still run normally
    $source = Source::factory()->create([
        'source_name' => 'Science Notes',
        'primary_domain' => 'sciencenotes.example.com',
        'description' => 'Science commentary.',
        'status_meta' => Source::STATUS_SUCCESS,
        'status_tagging' => Source::STATUS_PENDING,
        'topic' => null,
    ]);
    UserSourceSetting::create(['user_id' => $owner->id, 'source_id' => $source->id, 'status' => 'active']);
    app()->instance(NewsletterPlatformPage::class, redesignPlatformPage());
    app()->call([new ClassifySourceJob($source->id, $owner->id), 'handle']);

    expect($source->fresh()->status_tagging)->toBe(Source::STATUS_SUCCESS)
        ->and($source->fresh()->topic)->toBe('science');

    // Ollama comes up -> try again -> switch succeeds
    $ollamaUp = true;
    $page->call('useProvider', 'ollama')
        ->assertHasNoErrors()
        ->assertDispatched('ai-settings-updated');

    expect($aiSettings->activeProvider())->toBe(AiProvider::Ollama)
        ->and($health->status(AiProvider::Ollama))->toBe(AiConnectionStatus::Healthy);
});

// Journey 4: Rotate a key and change only the model
it('journey 4: preserves the old key on a failed edit, replaces it on a passing edit, and keeps key and consent on model-only edit', function () {
    $owner = User::factory()->create([
        'email' => 'owner@example.com',
        'preferences' => [
            'auto_tagging' => true,
            'auto_tagging_provider' => 'gemini',
            'auto_tagging_consented_at' => now()->toIso8601String(),
        ],
    ]);
    allowCeUser($owner);
    $this->actingAs($owner);

    Http::fake([
        'https://generativelanguage.googleapis.com/*' => function (Request $request) {
            if ($request->header('x-goog-api-key') === ['fake-journey4-bad-0000']) {
                return Http::response(['error' => ['code' => 403, 'message' => 'Rejected', 'status' => 'PERMISSION_DENIED']], 403);
            }

            return Http::response(redesignGeminiOk(), 200);
        },
    ]);

    $aiSettings = app(AiSettings::class);
    $health = app(AiConnectionHealth::class);

    $page = Livewire::test(AiSettingsComponent::class)
        ->call('connect', 'gemini', 'fake-journey4-old-1111', null, 'gemini-2.5-flash-lite')
        ->assertHasNoErrors();

    // Edit with a bad key: rejected, old key survives and stays healthy
    $page->call('updateConnection', 'gemini', 'fake-journey4-bad-0000', null, 'gemini-2.5-flash-lite')
        ->assertHasErrors(['apiKey'])
        ->assertSee('API key was rejected.')
        ->assertDontSee('fake-journey4-bad-0000');

    expect(json_encode($page->snapshot))->not->toContain('fake-journey4-bad-0000')
        ->and($aiSettings->resolve(AiProvider::Gemini)->apiKey)->toBe('fake-journey4-old-1111')
        ->and($health->status(AiProvider::Gemini))->toBe(AiConnectionStatus::Healthy);

    // Old key still works on testConnection
    $page->call('testConnection', 'gemini')
        ->assertHasNoErrors()
        ->assertSee('Connection succeeded.');

    // Edit with a good new key: replaces old key
    $page->call('updateConnection', 'gemini', 'fake-journey4-new-2222', null, 'gemini-2.5-flash-lite')
        ->assertHasNoErrors()
        ->assertDispatched('ai-settings-updated')
        ->assertDontSee('fake-journey4-new-2222');

    expect($aiSettings->resolve(AiProvider::Gemini)->apiKey)->toBe('fake-journey4-new-2222')
        ->and($health->status(AiProvider::Gemini))->toBe(AiConnectionStatus::Healthy);

    // Change only the model with empty key: key kept, model updated, no new consent asked
    $page->call('updateConnection', 'gemini', '', null, 'gemini-2.5-flash')
        ->assertHasNoErrors()
        ->assertSee('gemini-2.5-flash');

    expect($aiSettings->resolve(AiProvider::Gemini)->apiKey)->toBe('fake-journey4-new-2222')
        ->and($aiSettings->resolve(AiProvider::Gemini)->model)->toBe('gemini-2.5-flash')
        ->and($owner->fresh()->acceptsAiProvider(AiProvider::Gemini))->toBeTrue();
});

// Journey 5 (server-side guards): state isolation and refusal before rate limit / HTTP
it('journey 5: guards connect, updateConnection, useProvider, and testConnection against wrong configuration states before rate limit and HTTP', function () {
    $owner = User::factory()->create(['email' => 'owner@example.com', 'preferences' => []]);
    allowCeUser($owner);
    $this->actingAs($owner);

    Http::fake([
        'https://generativelanguage.googleapis.com/*' => Http::response(redesignGeminiOk(), 200),
    ]);

    $page = Livewire::test(AiSettingsComponent::class);

    // Unconfigured provider: updateConnection, useProvider, and testConnection refuse without HTTP and without burning rate limit
    $page->call('updateConnection', 'gemini', 'fake-key-1111', null, null);
    $page->call('useProvider', 'gemini');
    $page->call('testConnection', 'gemini');
    $page->call('useProvider', 'ollama');
    $page->call('testConnection', 'ollama');
    $page->call('testConnection', 'gemini');

    Http::assertNothingSent();
    expect(AiSetting::count())->toBe(0);

    // All 5 rate-limit tokens are still intact (proving refused calls ran before the rate limiter)
    $page->call('connect', 'gemini', 'fake-key-1111', null, null)->assertHasNoErrors();
    for ($i = 1; $i <= 4; $i++) {
        $page->call('testConnection', 'gemini')->assertSee('Connection succeeded.');
    }
    Http::assertSentCount(5);

    // Connect refuses an already-configured provider without sending an HTTP request
    $this->travel(2)->minutes();
    $page->call('connect', 'gemini', 'fake-key-2222', null, null);
    Http::assertSentCount(5);
    expect(app(AiSettings::class)->resolve(AiProvider::Gemini)->apiKey)->toBe('fake-key-1111');

    // Unreadable provider: useProvider and testConnection refuse without sending HTTP
    DB::table('ai_settings')->where('provider', 'gemini')->update(['api_key' => 'corrupted-ciphertext']);
    $page->call('useProvider', 'gemini');
    $page->call('testConnection', 'gemini');
    Http::assertSentCount(5);
});

// Journey 6: Break and recover
it('journey 6: shows red badge, reason, and menu mark when a job rejects the key, and clears all with one backfill on edit', function () {
    Bus::fake([BackfillSourceClassificationJob::class, ClassifySourceJob::class]);

    $owner = User::factory()->create([
        'email' => 'owner@example.com',
        'preferences' => ['auto_tagging' => true, 'auto_tagging_provider' => 'gemini'],
    ]);
    allowCeUser($owner);
    $this->actingAs($owner);

    $accept = true;
    Http::fake([
        'https://generativelanguage.googleapis.com/*' => function () use (&$accept) {
            return $accept
                ? Http::response(redesignGeminiOk(), 200)
                : Http::response(['error' => ['code' => 403, 'message' => 'Rejected', 'status' => 'PERMISSION_DENIED']], 403);
        },
    ]);

    $aiSettings = app(AiSettings::class);
    $health = app(AiConnectionHealth::class);

    $aiSettings->save(AiProvider::Gemini, 'fake-journey6-1111', null, 'gemini-2.5-flash-lite');
    $health->record($aiSettings->resolve(), null);

    // Reset backfill after initial setup
    (new UniqueLock(app(CacheRepository::class)))->release(new BackfillSourceClassificationJob($owner->id));
    Bus::fake([BackfillSourceClassificationJob::class, ClassifySourceJob::class]);

    // A background job hits 403 -> health becomes Failed, red badge, reason, menu mark
    $accept = false;
    $source = Source::factory()->create([
        'source_name' => 'Design Feed',
        'primary_domain' => 'designfeed.example.com',
        'description' => 'Design articles.',
        'status_meta' => Source::STATUS_SUCCESS,
        'status_tagging' => Source::STATUS_PENDING,
        'topic' => null,
    ]);
    UserSourceSetting::create(['user_id' => $owner->id, 'source_id' => $source->id, 'status' => 'active']);
    app()->instance(NewsletterPlatformPage::class, redesignPlatformPage());
    app()->call([new ClassifySourceJob($source->id, $owner->id), 'handle']);

    $brokenPage = Livewire::test(AiSettingsComponent::class)
        ->assertSee('In use')
        ->assertSee('API key was rejected.');

    expect(redesignInUseBadge($brokenPage->html()))->not->toBeNull()->toContain('red')
        ->and(redesignMenuMarked())->toBeTrue();

    // Edit with a working key -> emerald badge, reason gone, menu mark off, waiting sources queued once
    $accept = true;
    $brokenPage->call('updateConnection', 'gemini', 'fake-journey6-2222', null, 'gemini-2.5-flash-lite')
        ->assertHasNoErrors()
        ->assertDispatched('ai-settings-updated')
        ->assertDispatched('ai-attention-changed', needed: false)
        ->assertDontSee('API key was rejected.');

    expect(redesignInUseBadge($brokenPage->html()))->not->toBeNull()->toContain('emerald')
        ->and(redesignMenuMarked())->toBeFalse()
        ->and($health->status(AiProvider::Gemini))->toBe(AiConnectionStatus::Healthy);

    Bus::assertDispatchedTimes(BackfillSourceClassificationJob::class, 1);
});

// Journey 7: Disconnect (including Ollama in use never falling back to Gemini, and reconnecting same provider queuing waiting sources)
it('journey 7: disconnects inactive and active providers safely, never switches to Gemini when disconnecting Ollama, and queues waiting sources on reconnect', function () {
    Bus::fake([BackfillSourceClassificationJob::class]);

    $owner = User::factory()->create([
        'email' => 'owner@example.com',
        'preferences' => ['auto_tagging' => true, 'auto_tagging_provider' => 'gemini'],
    ]);
    allowCeUser($owner);
    $this->actingAs($owner);

    Http::fake([
        'https://generativelanguage.googleapis.com/*' => Http::response(redesignGeminiOk(), 200),
        'http://ollama.local:11434/*' => Http::response(redesignOllamaOk(), 200),
    ]);

    $aiSettings = app(AiSettings::class);

    // Connect Gemini (in use), then Ollama (waiting), then switch to Ollama
    $page = Livewire::test(AiSettingsComponent::class)
        ->call('connect', 'gemini', 'fake-journey7-gem-1111', null, 'gemini-2.5-flash-lite')
        ->assertHasNoErrors()
        ->call('connect', 'ollama', null, 'http://ollama.local:11434', 'llama3.2:3b')
        ->assertHasNoErrors()
        ->call('useProvider', 'ollama')
        ->assertHasNoErrors();

    expect($aiSettings->activeProvider())->toBe(AiProvider::Ollama);

    // 1. Disconnect the one not in use (Gemini): Ollama stays in use
    $page->call('disconnect', 'gemini')
        ->assertHasNoErrors()
        ->assertSee('In use');

    expect($aiSettings->activeProvider())->toBe(AiProvider::Ollama)
        ->and($aiSettings->resolve(AiProvider::Gemini)->isConfigured())->toBeFalse()
        ->and($aiSettings->resolve(AiProvider::Ollama)->isConfigured())->toBeTrue();

    // Reconnect Gemini while Ollama is in use: Gemini does NOT take over
    $page->call('connect', 'gemini', 'fake-journey7-gem-1111', null, 'gemini-2.5-flash-lite')
        ->assertHasNoErrors();

    expect($aiSettings->activeProvider())->toBe(AiProvider::Ollama);

    // 2. Disconnect Ollama (in use) while Gemini is configured: NEVER falls back to Gemini!
    $page->call('disconnect', 'ollama')
        ->assertHasNoErrors()
        ->assertDontSee('In use')
        ->assertSee('No provider is in use, so new sources are not described.');

    expect($aiSettings->activeProvider())->toBe(AiProvider::Ollama)
        ->and($aiSettings->isConfigured())->toBeFalse()
        ->and($aiSettings->resolve(AiProvider::Gemini)->isConfigured())->toBeTrue()
        ->and(AiSetting::where('is_active', true)->pluck('provider')->all())->toBe(['ollama']);

    // 3. Use Gemini -> Gemini becomes in use, note disappears
    $page->call('useProvider', 'gemini')
        ->assertHasNoErrors()
        ->assertSee('In use')
        ->assertDontSee('No provider is in use, so new sources are not described.');

    expect($aiSettings->activeProvider())->toBe(AiProvider::Gemini)
        ->and($aiSettings->isConfigured())->toBeTrue();

    // 4. Connect Ollama again (after the 1-minute shared test window) while Gemini is in use: Ollama does NOT take over
    $this->travel(2)->minutes();
    $page->call('connect', 'ollama', null, 'http://ollama.local:11434', 'llama3.2:3b')
        ->assertHasNoErrors();

    expect($aiSettings->activeProvider())->toBe(AiProvider::Gemini);

    // 5. Disconnect Gemini and reconnect Gemini with the SAME key & model -> goes into use and queues waiting sources
    (new UniqueLock(app(CacheRepository::class)))->release(new BackfillSourceClassificationJob($owner->id));
    Bus::fake([BackfillSourceClassificationJob::class]);

    $page->call('disconnect', 'gemini')
        ->assertHasNoErrors()
        ->assertDontSee('In use');

    expect($aiSettings->isConfigured())->toBeFalse();

    $page->call('connect', 'gemini', 'fake-journey7-gem-1111', null, 'gemini-2.5-flash-lite')
        ->assertHasNoErrors()
        ->assertSee('In use');

    expect($aiSettings->activeProvider())->toBe(AiProvider::Gemini)
        ->and($aiSettings->isConfigured())->toBeTrue();

    Bus::assertDispatchedTimes(BackfillSourceClassificationJob::class, 1);
});

// Journey 8: .env key lifecycle and switching back to env-only Gemini with no DB row
it('journey 8: handles env-only Gemini from untested to tested, override, remove saved key, and switching to Ollama and back with no DB row', function () {
    config(['prism.providers.gemini.api_key' => 'fake-journey8-env-1234']);

    $owner = User::factory()->create(['email' => 'owner@example.com', 'preferences' => []]);
    allowCeUser($owner);
    $this->actingAs($owner);

    Http::fake([
        'https://generativelanguage.googleapis.com/*' => Http::response(redesignGeminiOk(), 200),
        'http://ollama.local:11434/*' => Http::response(redesignOllamaOk(), 200),
    ]);

    $aiSettings = app(AiSettings::class);
    $health = app(AiConnectionHealth::class);

    // Starts with only .env key: In use (zinc), "Not tested yet.", no Disconnect/Remove saved key action
    $page = Livewire::test(AiSettingsComponent::class)
        ->assertOk()
        ->assertSee('In use')
        ->assertSee('Uses the API key in your .env file.')
        ->assertSee('Not tested yet.')
        ->assertDontSee('Remove saved key')
        ->assertDontSee('fake-journey8-env-1234');

    expect(redesignInUseBadge($page->html()))->not->toBeNull()->toContain('zinc')
        ->and($aiSettings->resolve()->origin)->toBe('env')
        ->and(AiSetting::where('provider', 'gemini')->exists())->toBeFalse();

    // Test .env connection -> emerald badge
    $page->call('testConnection', 'gemini')
        ->assertHasNoErrors()
        ->assertSee('Connection succeeded.');

    expect(redesignInUseBadge($page->html()))->not->toBeNull()->toContain('emerald')
        ->and($health->status(AiProvider::Gemini))->toBe(AiConnectionStatus::Healthy);

    // Override with a saved key via Edit -> shows Remove saved key
    $page->call('updateConnection', 'gemini', 'fake-journey8-saved-5678', null, 'gemini-2.5-flash')
        ->assertHasNoErrors()
        ->assertDontSee('in your .env file')
        ->assertSee('Remove saved key')
        ->assertDontSee('fake-journey8-saved-5678');

    expect($aiSettings->resolve()->origin)->toBe('settings')
        ->and($aiSettings->resolve()->apiKey)->toBe('fake-journey8-saved-5678')
        ->and($aiSettings->resolve()->model)->toBe('gemini-2.5-flash');

    // Remove saved key -> back to .env with default model
    $page->call('disconnect', 'gemini')
        ->assertHasNoErrors()
        ->assertSee('Uses the API key in your .env file.')
        ->assertDontSee('Remove saved key');

    expect($aiSettings->resolve()->origin)->toBe('env')
        ->and($aiSettings->resolve()->apiKey)->toBe('fake-journey8-env-1234')
        ->and($aiSettings->resolve()->model)->toBe('gemini-2.5-flash-lite');

    // Delete Gemini's DB row completely so only .env exists, connect & switch to Ollama, then switch back to Gemini
    AiSetting::where('provider', 'gemini')->delete();
    expect(AiSetting::where('provider', 'gemini')->exists())->toBeFalse();

    $page->call('connect', 'ollama', null, 'http://ollama.local:11434', 'llama3.2:3b')
        ->assertHasNoErrors()
        ->call('useProvider', 'ollama')
        ->assertHasNoErrors();

    expect($aiSettings->activeProvider())->toBe(AiProvider::Ollama);

    $page->call('useProvider', 'gemini')
        ->assertHasNoErrors();

    expect($aiSettings->activeProvider())->toBe(AiProvider::Gemini)
        ->and($aiSettings->resolve()->origin)->toBe('env')
        ->and($aiSettings->resolve()->apiKey)->toBe('fake-journey8-env-1234');
});

// Journey 9: Unreadable key
it('journey 9: shows a red badge for an unreadable key and recovers via edit or via disconnect back to .env', function () {
    $owner = User::factory()->create(['email' => 'owner@example.com', 'preferences' => []]);
    allowCeUser($owner);
    $this->actingAs($owner);

    Http::fake([
        'https://generativelanguage.googleapis.com/*' => Http::response(redesignGeminiOk(), 200),
    ]);

    $aiSettings = app(AiSettings::class);

    // 1. Corrupted key with no .env fallback: red In use badge + unreadable message + Edit
    DB::table('ai_settings')->insert([
        'provider' => 'gemini',
        'api_key' => 'corrupted-ciphertext-payload',
        'model' => null,
        'is_active' => true,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $page = Livewire::test(AiSettingsComponent::class)
        ->assertOk()
        ->assertSee('In use')
        ->assertSee("The saved key can't be read. Enter it again.", false)
        ->assertSee('Edit')
        ->assertDontSee('corrupted-ciphertext-payload');

    expect(redesignInUseBadge($page->html()))->not->toBeNull()->toContain('red')
        ->and($aiSettings->isConfigured())->toBeFalse();

    // Recover by entering a new key via Edit
    $page->call('updateConnection', 'gemini', 'fake-journey9-fixed-1111', null, null)
        ->assertHasNoErrors()
        ->assertDontSee("The saved key can't be read. Enter it again.", false);

    expect(redesignInUseBadge($page->html()))->not->toBeNull()->toContain('emerald')
        ->and($aiSettings->resolve()->apiKey)->toBe('fake-journey9-fixed-1111');

    // 2. Repeat with .env key behind a corrupted DB key: Disconnect falls back to .env
    config(['prism.providers.gemini.api_key' => 'fake-journey9-env-9999']);
    DB::table('ai_settings')->where('provider', 'gemini')->update(['api_key' => 'corrupted-ciphertext-again']);

    $envBehindPage = Livewire::test(AiSettingsComponent::class)
        ->assertSee('In use')
        ->assertSee("The saved key can't be read. Enter it again.", false);

    expect(redesignInUseBadge($envBehindPage->html()))->not->toBeNull()->toContain('red');

    $envBehindPage->call('disconnect', 'gemini')
        ->assertHasNoErrors()
        ->assertDontSee("The saved key can't be read. Enter it again.", false);

    expect($aiSettings->resolve()->origin)->toBe('env')
        ->and($aiSettings->resolve()->apiKey)->toBe('fake-journey9-env-9999');
});

// Journey 10: Consent across provider switches
it('journey 10: pauses a member on provider switch, resumes after they accept, and asks again when switching back', function () {
    Bus::fake([BackfillSourceClassificationJob::class]);

    $owner = User::factory()->create(['email' => 'owner@example.com', 'preferences' => []]);
    $member = User::factory()->create([
        'email' => 'member@example.com',
        'preferences' => [
            'auto_tagging' => true,
            'auto_tagging_provider' => 'gemini',
            'auto_tagging_consented_at' => now()->toIso8601String(),
        ],
    ]);
    allowCeUser($owner, $member);

    Http::fake([
        'https://generativelanguage.googleapis.com/*' => Http::response(redesignGeminiOk(), 200),
        'http://ollama.local:11434/*' => Http::response(redesignOllamaOk(), 200),
    ]);

    // Owner sets up Gemini and Ollama, then switches to Ollama
    $this->actingAs($owner);
    Livewire::test(AiSettingsComponent::class)
        ->call('connect', 'gemini', 'fake-journey10-gem-1111', null, 'gemini-2.5-flash-lite')
        ->assertHasNoErrors()
        ->call('connect', 'ollama', null, 'http://ollama.local:11434', 'llama3.2:3b')
        ->assertHasNoErrors()
        ->call('useProvider', 'ollama')
        ->assertHasNoErrors();

    // Member's tagging is paused: job skips and Content asks for Ollama consent
    expect($member->fresh()->acceptsAiProvider(AiProvider::Ollama))->toBeFalse();

    $this->actingAs($member);
    $memberContent = Livewire::test(SourceSettings::class)
        ->assertSee('Your AI provider is now Ollama');

    // Member accepts Ollama
    $memberContent
        ->call('openAutoTaggingModal')
        ->assertSet('showAutoTaggingModal', true)
        ->call('confirmAutoTagging')
        ->assertSet('auto_tagging', true);

    expect($member->fresh()->acceptsAiProvider(AiProvider::Ollama))->toBeTrue()
        ->and($member->fresh()->acceptsAiProvider(AiProvider::Gemini))->toBeFalse();

    // Owner switches back to Gemini -> member is asked again (only the last accepted provider is kept)
    $this->actingAs($owner);
    Livewire::test(AiSettingsComponent::class)
        ->call('useProvider', 'gemini')
        ->assertHasNoErrors();

    $this->actingAs($member);
    Livewire::test(SourceSettings::class)
        ->assertSee('Your AI provider is now Google Gemini');

    expect($member->fresh()->acceptsAiProvider(AiProvider::Gemini))->toBeFalse();
});

// Journey 11: Rate limits across all testing actions & temporary 429/503 errors
it('journey 11: enforces the shared 5-per-minute limit across connect, edit, and use without changing state, and leaves stored health alone on 429/503', function (int $tempStatus, AiConnectionProblem $tempProblem) {
    $owner = User::factory()->create(['email' => 'owner@example.com', 'preferences' => []]);
    allowCeUser($owner);
    $this->actingAs($owner);

    $mode = 'ok';
    Http::fake([
        'https://generativelanguage.googleapis.com/*' => function () use (&$mode, $tempStatus) {
            return $mode === 'ok'
                ? Http::response(redesignGeminiOk(), 200)
                : Http::response(['error' => ['code' => $tempStatus, 'message' => 'Temp error']], $tempStatus);
        },
        'http://ollama.local:11434/*' => Http::response(redesignOllamaOk(), 200),
    ]);

    $aiSettings = app(AiSettings::class);
    $health = app(AiConnectionHealth::class);

    $aiSettings->save(AiProvider::Gemini, 'fake-journey11-gem-1111', null, 'gemini-2.5-flash-lite');
    $health->record($aiSettings->resolve(AiProvider::Gemini), null);

    // Temporary 429/503 during a row test shows its message in $results and leaves the emerald badge & stored health alone
    $mode = 'temp';
    $page = Livewire::test(AiSettingsComponent::class)
        ->call('testConnection', 'gemini')
        ->assertOk()
        ->assertSee($tempProblem->message(AiProvider::Gemini));

    expect($page->get('results.gemini'))->toBe([
        'ok' => false,
        'message' => $tempProblem->message(AiProvider::Gemini),
    ])
        ->and($health->status(AiProvider::Gemini))->toBe(AiConnectionStatus::Healthy)
        ->and(redesignInUseBadge($page->html()))->not->toBeNull()->toContain('emerald');

    // Exhaust the remaining 4 tests (5 total in this minute)
    $mode = 'ok';
    for ($i = 1; $i <= 4; $i++) {
        $page->call('testConnection', 'gemini')->assertSee('Connection succeeded.');
    }
    Http::assertSentCount(5);

    // 6th test in Connect, Edit, and Use: nothing changes and no HTTP request is sent
    $page->call('connect', 'ollama', null, 'http://ollama.local:11434', 'llama3.2:3b')
        ->assertHasErrors(['connection']);
    expect(AiSetting::where('provider', 'ollama')->exists())->toBeFalse();

    $page->call('updateConnection', 'gemini', 'fake-journey11-new-2222', null, 'gemini-2.5-flash')
        ->assertHasErrors(['connection']);
    expect($aiSettings->resolve(AiProvider::Gemini)->apiKey)->toBe('fake-journey11-gem-1111')
        ->and($aiSettings->resolve(AiProvider::Gemini)->model)->toBe('gemini-2.5-flash-lite');

    $aiSettings->save(AiProvider::Ollama, null, 'http://ollama.local:11434', 'llama3.2:3b', activate: false);
    $page->call('useProvider', 'ollama')
        ->assertHasNoErrors()
        ->assertSet('results.ollama.ok', false);
    expect($aiSettings->activeProvider())->toBe(AiProvider::Gemini);

    Http::assertSentCount(5);
})->with([
    '429 rate limited' => [429, AiConnectionProblem::RateLimited],
    '503 overloaded' => [503, AiConnectionProblem::Overloaded],
]);

// Journey 12: Access and secrets
it('journey 12: enforces 403 for non-owners on every action and keeps typed and saved keys out of HTML and snapshot', function () {
    $owner = User::factory()->create(['email' => 'owner@example.com', 'preferences' => []]);
    $member = User::factory()->create(['email' => 'member@example.com', 'preferences' => []]);
    allowCeUser($owner, $member);

    // Non-owner cannot mount
    $this->actingAs($member);
    Livewire::test(AiSettingsComponent::class)->assertStatus(403);

    // Non-owner gets 403 on every action when owner privileges are lost
    $this->actingAs($owner);
    foreach ([
        ['connect', ['gemini', 'fake-journey12-secret-9999', null, null]],
        ['updateConnection', ['gemini', 'fake-journey12-secret-9999', null, null]],
        ['useProvider', ['gemini']],
        ['testConnection', ['gemini']],
        ['disconnect', ['gemini']],
    ] as [$action, $args]) {
        allowCeUser($owner, $member);
        $comp = Livewire::test(AiSettingsComponent::class)->assertOk();
        allowCeUser($member, $owner);
        $comp->call($action, ...$args)->assertStatus(403);
    }

    // Secrets absent from HTML and snapshot on failed connect, successful connect, and failed edit
    allowCeUser($owner, $member);
    $this->actingAs($owner);

    $accept = false;
    Http::fake([
        'https://generativelanguage.googleapis.com/*' => function () use (&$accept) {
            return $accept
                ? Http::response(redesignGeminiOk(), 200)
                : Http::response(['error' => ['code' => 403, 'message' => 'Rejected', 'status' => 'PERMISSION_DENIED']], 403);
        },
    ]);

    $failedKey = 'fake-journey12-failed-1111';
    $savedKey = 'fake-journey12-saved-2222';
    $failedEditKey = 'fake-journey12-editbad-3333';

    $page = Livewire::test(AiSettingsComponent::class)
        ->call('connect', 'gemini', $failedKey, null, null)
        ->assertHasErrors(['apiKey'])
        ->assertDontSee($failedKey);
    expect(json_encode($page->snapshot))->not->toContain($failedKey);

    $accept = true;
    $page->call('connect', 'gemini', $savedKey, null, null)
        ->assertHasNoErrors()
        ->assertDontSee($savedKey);
    expect(json_encode($page->snapshot))->not->toContain($savedKey);

    $accept = false;
    $page->call('updateConnection', 'gemini', $failedEditKey, null, null)
        ->assertHasErrors(['apiKey'])
        ->assertDontSee($failedEditKey)
        ->assertDontSee($savedKey);
    expect(json_encode($page->snapshot))->not->toContain($failedEditKey)
        ->and(json_encode($page->snapshot))->not->toContain($savedKey);
});

it('keeps a failed connection\'s errors out of the other provider\'s window', function () {
    $owner = User::factory()->create(['email' => 'owner@example.com']);
    allowCeUser($owner);
    $this->actingAs($owner);

    $windowOf = fn (string $html, string $provider): string => collect(explode('aiConnectionForm({', $html))
        ->first(fn (string $part) => str_contains(Str::before($part, '})'), "provider: '{$provider}'"));

    $page = Livewire::test(AiSettingsComponent::class)
        ->call('connect', 'ollama', null, 'http://ollama.local:11434', '')
        ->assertHasErrors(['model']);
    $message = e($page->errors()->first('model'));

    expect($windowOf($page->html(), 'ollama'))->toContain($message)
        ->and(Str::before($windowOf($page->html(), 'gemini'), '</form>'))->not->toContain($message);
});
