<?php

declare(strict_types=1);

use App\Enums\AiProvider;
use App\Jobs\BackfillSourceClassificationJob;
use App\Jobs\ClassifySourceJob;
use App\Livewire\Settings\SourceSettings;
use App\Models\Source;
use App\Models\User;
use App\Models\UserSourceSetting;
use App\Services\Ai\AiSettings;
use App\Services\Tagging\NewsletterPlatformPage;
use App\Services\Tagging\PrismSourceClassifier;
use App\Services\Tagging\SourceClassificationDispatcher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

uses(RefreshDatabase::class);

function consentTestPlatformPage(): NewsletterPlatformPage
{
    return new class extends NewsletterPlatformPage
    {
        public function fetchDescription(string $senderEmail): ?string
        {
            return null;
        }
    };
}

function consentTestOpenAiResponse(string $topic = 'design', string $purpose = 'publication'): array
{
    return [
        'id' => 'resp_consent_1',
        'model' => 'gpt-6-luna',
        'status' => 'completed',
        'output' => [[
            'type' => 'message',
            'status' => 'completed',
            'role' => 'assistant',
            'content' => [[
                'type' => 'output_text',
                'text' => json_encode(['topic' => $topic, 'purpose' => $purpose], JSON_THROW_ON_ERROR),
            ]],
        ]],
        'usage' => ['input_tokens' => 10, 'output_tokens' => 5],
    ];
}

beforeEach(function () {
    Http::preventStrayRequests();
    config([
        'prism.providers.gemini.api_key' => '',
        'tagging.model' => 'gemini-2.5-flash-lite',
    ]);
});

it('treats a legacy opted-in user without auto_tagging_provider as having accepted Gemini only', function () {
    $user = User::factory()->create(['preferences' => ['auto_tagging' => true]]);

    expect($user->usesAutoTagging())->toBeTrue()
        ->and($user->acceptsAiProvider(AiProvider::Gemini))->toBeTrue()
        ->and($user->acceptsAiProvider(AiProvider::OpenAI))->toBeFalse()
        ->and($user->acceptsAiProvider(AiProvider::Anthropic))->toBeFalse()
        ->and($user->acceptsAiProvider(AiProvider::Ollama))->toBeFalse();
});

it('walks through consent across provider switch, paused classification, re-consent, and switching back', function () {
    Bus::fake([BackfillSourceClassificationJob::class, ClassifySourceJob::class]);

    $aiSettings = app(AiSettings::class);
    $aiSettings->save(AiProvider::Gemini, 'fake-consent-gemini-1111', null, 'gemini-2.5-flash-lite');

    $user = User::factory()->create(['email' => 'member@example.com', 'preferences' => []]);
    allowCeUser($user);
    $this->actingAs($user);

    // 1. User accepts Gemini
    $settings = Livewire::test(SourceSettings::class)
        ->assertSet('auto_tagging', false)
        ->call('openAutoTaggingModal')
        ->assertSet('showAutoTaggingModal', true)
        ->assertSet('modalProvider', 'gemini')
        ->assertSee("Google's Gemini")
        ->call('confirmAutoTagging')
        ->assertSet('auto_tagging', true)
        ->assertSet('showAutoTaggingModal', false);

    $user->refresh();
    expect($user->preferences['auto_tagging'])->toBeTrue()
        ->and($user->preferences['auto_tagging_provider'])->toBe('gemini')
        ->and($user->acceptsAiProvider(AiProvider::Gemini))->toBeTrue()
        ->and($user->acceptsAiProvider(AiProvider::OpenAI))->toBeFalse();

    // 2. Owner switches active provider to OpenAI
    $aiSettings->save(AiProvider::OpenAI, 'fake-consent-openai-2222', null, 'gpt-6-luna');

    // Existing tags remain visible, but OpenAI is not accepted yet
    expect($user->fresh()->usesAutoTagging())->toBeTrue()
        ->and($user->fresh()->acceptsAiProvider(AiProvider::OpenAI))->toBeFalse();

    // 3. Queued job, dispatcher, backfill, and reclassify all send/dispatch nothing for OpenAI
    $source = Source::factory()->create([
        'source_name' => 'Design Dispatch',
        'primary_domain' => 'designdispatch.example.com',
        'description' => 'Weekly articles on product design.',
        'status_meta' => Source::STATUS_SUCCESS,
        'status_tagging' => Source::STATUS_PENDING,
        'topic' => null,
    ]);
    UserSourceSetting::create(['user_id' => $user->id, 'source_id' => $source->id, 'status' => 'active']);

    (new ClassifySourceJob($source->id, $user->id))
        ->handle(app(PrismSourceClassifier::class), consentTestPlatformPage(), app(AiSettings::class));

    Http::assertNothingSent();
    expect($source->fresh()->status_tagging)->toBe(Source::STATUS_PENDING);

    expect(SourceClassificationDispatcher::dispatchForNewSubscriber($source, $user->id))->toBeFalse()
        ->and(SourceClassificationDispatcher::dispatchForAnySubscriber($source))->toBeFalse();
    (new BackfillSourceClassificationJob($user->id))->handle(app(\App\Services\Ai\AiSettings::class));
    $this->artisan('tagging:reclassify', ['--user' => $user->id])->assertFailed();
    Bus::assertNotDispatched(ClassifySourceJob::class);

    // 4. Settings > Sources shows the provider-change notice and lets the user accept OpenAI
    $settings
        ->dispatch('ai-settings-updated')
        ->assertSet('auto_tagging', true)
        ->assertSee('Your AI provider is now OpenAI')
        ->call('openAutoTaggingModal')
        ->assertSet('showAutoTaggingModal', true)
        ->assertSet('modalProvider', 'openai')
        ->assertSee('OpenAI')
        ->assertSee('for YouTube channels they come from YouTube, read with your Google sign-in')
        ->call('confirmAutoTagging')
        ->assertSet('auto_tagging', true)
        ->assertSet('showAutoTaggingModal', false)
        ->assertDontSee('Your AI provider is now OpenAI');

    $user->refresh();
    expect($user->preferences['auto_tagging_provider'])->toBe('openai')
        ->and($user->acceptsAiProvider(AiProvider::OpenAI))->toBeTrue();

    // 5. Now the job runs and classifies with OpenAI
    Http::fake([
        'https://api.openai.com/*' => Http::response(consentTestOpenAiResponse('design', 'publication'), 200),
    ]);

    (new ClassifySourceJob($source->id, $user->id))
        ->handle(app(PrismSourceClassifier::class), consentTestPlatformPage(), app(AiSettings::class));

    Http::assertSentCount(1);
    Http::assertSent(fn (Request $request): bool => str_starts_with($request->url(), 'https://api.openai.com/v1/responses'));
    expect($source->fresh()->status_tagging)->toBe(Source::STATUS_SUCCESS)
        ->and($source->fresh()->topic)->toBe('design');

    // 6. Owner switches back to Gemini: consent is asked again because only the last accepted provider is stored
    $aiSettings->save(AiProvider::Gemini, null, null, 'gemini-2.5-flash-lite');

    expect($user->fresh()->acceptsAiProvider(AiProvider::Gemini))->toBeFalse();

    $secondSource = Source::factory()->create([
        'source_name' => 'Second Feed',
        'primary_domain' => 'second.example.com',
        'description' => 'Another publication.',
        'status_meta' => Source::STATUS_SUCCESS,
        'status_tagging' => Source::STATUS_PENDING,
        'topic' => null,
    ]);

    (new ClassifySourceJob($secondSource->id, $user->id))
        ->handle(app(PrismSourceClassifier::class), consentTestPlatformPage(), app(AiSettings::class));

    // Still only the 1 earlier OpenAI request; nothing sent to Gemini
    Http::assertSentCount(1);
    expect($secondSource->fresh()->status_tagging)->toBe(Source::STATUS_PENDING);

    $settings
        ->dispatch('ai-settings-updated')
        ->assertSet('auto_tagging', true)
        ->assertSee('Your AI provider is now Google Gemini');
});

it('requires no new consent when only the key or model changes for the active provider', function () {
    $aiSettings = app(AiSettings::class);
    $aiSettings->save(AiProvider::OpenAI, 'fake-openai-first-1111', null, 'gpt-6-luna');

    $user = User::factory()->create([
        'email' => 'member@example.com',
        'preferences' => [
            'auto_tagging' => true,
            'auto_tagging_provider' => 'openai',
        ],
    ]);
    allowCeUser($user);
    $this->actingAs($user);

    // Owner updates only the key and model on OpenAI
    $aiSettings->save(AiProvider::OpenAI, 'fake-openai-second-2222', null, 'gpt-6-luna-custom');

    expect($user->fresh()->acceptsAiProvider(AiProvider::OpenAI))->toBeTrue();

    Livewire::test(SourceSettings::class)
        ->assertSet('auto_tagging', true)
        ->assertDontSee('Your AI provider is now');

    Http::fake([
        'https://api.openai.com/*' => Http::response(consentTestOpenAiResponse('software_development', 'publication', 'gpt-6-luna-custom'), 200),
    ]);

    $source = Source::factory()->create([
        'source_name' => 'Code Notes',
        'primary_domain' => 'codenotes.example.com',
        'description' => 'Software engineering essays.',
        'status_meta' => Source::STATUS_SUCCESS,
        'status_tagging' => Source::STATUS_PENDING,
        'topic' => null,
    ]);

    (new ClassifySourceJob($source->id, $user->id))
        ->handle(app(PrismSourceClassifier::class), consentTestPlatformPage(), app(AiSettings::class));

    Http::assertSentCount(1);
    expect($source->fresh()->status_tagging)->toBe(Source::STATUS_SUCCESS)
        ->and($source->fresh()->topic)->toBe('software_development');
});

it('records nothing and refreshes the modal when the owner switches provider while the consent modal is open', function () {
    Bus::fake([BackfillSourceClassificationJob::class]);

    $aiSettings = app(AiSettings::class);
    $aiSettings->save(AiProvider::OpenAI, 'fake-race-openai-1111', null, 'gpt-6-luna');

    $user = User::factory()->create(['email' => 'member@example.com', 'preferences' => []]);
    allowCeUser($user);
    $this->actingAs($user);

    // User opens the modal while OpenAI is active
    $component = Livewire::test(SourceSettings::class)
        ->call('openAutoTaggingModal')
        ->assertSet('showAutoTaggingModal', true)
        ->assertSet('modalProvider', 'openai')
        ->assertSee('OpenAI');

    // Owner switches active provider to Anthropic before user confirms
    $aiSettings->save(AiProvider::Anthropic, 'fake-race-anthropic-2222', null, 'claude-haiku-5-5');

    // Confirming records nothing, updates modalProvider to Anthropic, and keeps the modal open
    $component
        ->call('confirmAutoTagging')
        ->assertSet('showAutoTaggingModal', true)
        ->assertSet('modalProvider', 'anthropic')
        ->assertSet('auto_tagging', false)
        ->assertSee('Anthropic');

    expect($user->fresh()->preferences['auto_tagging'] ?? null)->toBeNull()
        ->and($user->fresh()->preferences['auto_tagging_provider'] ?? null)->toBeNull();
    Bus::assertNotDispatched(BackfillSourceClassificationJob::class);

    // Confirming again now accepts Anthropic
    $component
        ->call('confirmAutoTagging')
        ->assertSet('showAutoTaggingModal', false)
        ->assertSet('auto_tagging', true);

    expect($user->fresh()->preferences['auto_tagging'])->toBeTrue()
        ->and($user->fresh()->preferences['auto_tagging_provider'])->toBe('anthropic');
    Bus::assertDispatched(BackfillSourceClassificationJob::class, fn ($job) => $job->userId === $user->id);
});

it('allows a user to turn auto tagging off after a provider change without accepting the new provider', function () {
    Bus::fake([BackfillSourceClassificationJob::class]);

    $aiSettings = app(AiSettings::class);
    $aiSettings->save(AiProvider::OpenAI, 'fake-optout-openai-1111', null, 'gpt-6-luna');

    $user = User::factory()->create([
        'email' => 'member@example.com',
        'preferences' => [
            'auto_tagging' => true,
            'auto_tagging_provider' => 'gemini',
        ],
    ]);
    allowCeUser($user);
    $this->actingAs($user);

    Livewire::test(SourceSettings::class)
        ->assertSet('auto_tagging', true)
        ->assertSee('Your AI provider is now OpenAI')
        ->set('auto_tagging', false)
        ->assertSet('auto_tagging', false)
        ->assertSet('showAutoTaggingModal', false);

    $user->refresh();
    expect($user->preferences['auto_tagging'])->toBeFalse()
        ->and($user->preferences['auto_tagging_provider'])->toBe('gemini')
        ->and($user->acceptsAiProvider(AiProvider::OpenAI))->toBeFalse();
    Bus::assertNotDispatched(BackfillSourceClassificationJob::class);
});

it('explains that data goes to the owner server in the consent modal when Ollama is active', function () {
    app(AiSettings::class)->save(AiProvider::Ollama, null, 'http://ollama.local:11434', 'llama3.2:3b');

    $user = User::factory()->create(['email' => 'member@example.com', 'preferences' => []]);
    allowCeUser($user);
    $this->actingAs($user);

    Livewire::test(SourceSettings::class)
        ->call('openAutoTaggingModal')
        ->assertSet('showAutoTaggingModal', true)
        ->assertSet('modalProvider', 'ollama')
        ->assertSee('the Ollama server your instance owner set up')
        ->assertSee('for YouTube channels they come from YouTube, read with your Google sign-in');
});
