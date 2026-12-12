<?php

declare(strict_types=1);

use App\Livewire\Settings\AiSettings as AiSettingsComponent;
use App\Models\AiSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Livewire\Livewire;

uses(RefreshDatabase::class);

function fakeGeminiTestOkResponse(): array
{
    return [
        'candidates' => [
            [
                'content' => [
                    'parts' => [
                        [
                            'text' => json_encode([
                                'topic' => 'technology',
                                'purpose' => 'publication',
                            ], JSON_THROW_ON_ERROR),
                        ],
                    ],
                ],
                'finishReason' => 'STOP',
            ],
        ],
        'modelVersion' => 'gemini-test',
        'usageMetadata' => [
            'promptTokenCount' => 10,
            'candidatesTokenCount' => 5,
        ],
    ];
}

beforeEach(function () {
    Http::preventStrayRequests();
    config([
        'prism.providers.gemini.api_key' => '',
        'tagging.model' => 'gemini-2.5-flash-lite',
    ]);
});

it('tests the connection with a typed key without saving it and keeps the typed key in the field', function () {
    $owner = User::factory()->create(['email' => 'owner@example.com', 'email_verified_at' => now()]);
    allowCeUser($owner);
    $this->actingAs($owner);

    Http::fake([
        'https://generativelanguage.googleapis.com/*' => Http::response(fakeGeminiTestOkResponse(), 200),
    ]);

    $typedKey = 'fake-key-test-1234';

    $logged = [];
    Log::listen(function ($event) use (&$logged): void {
        $logged[] = $event->message.' '.json_encode($event->context);
    });

    Livewire::test(AiSettingsComponent::class)
        ->set('apiKey', $typedKey)
        ->call('testConnection')
        ->assertHasNoErrors()
        ->assertSee('Connection succeeded.')
        ->assertSet('apiKey', $typedKey);

    Http::assertSentCount(1);
    Http::assertSent(function (Request $request) use ($typedKey): bool {
        return $request->header('x-goog-api-key') === [$typedKey]
            && str_contains($request->url(), 'models/gemini-2.5-flash-lite:generateContent');
    });

    // Testing a typed key does not persist it
    expect(AiSetting::where('provider', 'gemini')->exists())->toBeFalse();

    foreach ($logged as $entry) {
        expect($entry)->not->toContain($typedKey);
    }
});

it('tests the connection with the effective stored key when the input field is empty', function () {
    $owner = User::factory()->create(['email' => 'owner@example.com', 'email_verified_at' => now()]);
    allowCeUser($owner);
    $this->actingAs($owner);

    $storedKey = 'fake-key-stored-5678';
    AiSetting::create([
        'provider' => 'gemini',
        'api_key' => $storedKey,
        'model' => 'gemini-2.5-flash',
    ]);

    Http::fake([
        'https://generativelanguage.googleapis.com/*' => Http::response(fakeGeminiTestOkResponse(), 200),
    ]);

    Livewire::test(AiSettingsComponent::class)
        ->set('apiKey', '')
        ->call('testConnection')
        ->assertHasNoErrors()
        ->assertSee('Connection succeeded.')
        ->assertSet('apiKey', '')
        ->assertDontSee($storedKey);

    Http::assertSentCount(1);
    Http::assertSent(function (Request $request) use ($storedKey): bool {
        return $request->header('x-goog-api-key') === [$storedKey]
            && str_contains($request->url(), 'models/gemini-2.5-flash:generateContent');
    });
});

it('handles a rejected key with a fixed message without leaking the raw provider response or logging the key', function () {
    $owner = User::factory()->create(['email' => 'owner@example.com', 'email_verified_at' => now()]);
    allowCeUser($owner);
    $this->actingAs($owner);

    $badKey = 'fake-key-rejected-9999';
    $rawLeak = 'RAW_GOOGLE_INVALID_KEY_INTERNAL_DETAIL';

    Http::fake([
        'https://generativelanguage.googleapis.com/*' => Http::response([
            'error' => [
                'code' => 403,
                'message' => $rawLeak.' '.$badKey,
                'status' => 'PERMISSION_DENIED',
            ],
        ], 403),
    ]);

    $logged = [];
    Log::listen(function ($event) use (&$logged): void {
        $logged[] = $event->message.' '.json_encode($event->context);
    });

    Livewire::test(AiSettingsComponent::class)
        ->set('apiKey', $badKey)
        ->call('testConnection')
        ->assertOk()
        ->assertSee('API key was rejected.')
        ->assertSet('apiKey', $badKey)
        ->assertDontSee($rawLeak);

    Http::assertSentCount(1);

    foreach ($logged as $entry) {
        expect($entry)->not->toContain($badKey);
    }
});

it('handles an unreachable provider with a fixed message without leaking raw exception details or logging the key', function () {
    $owner = User::factory()->create(['email' => 'owner@example.com', 'email_verified_at' => now()]);
    allowCeUser($owner);
    $this->actingAs($owner);

    $typedKey = 'fake-key-unreachable-3456';
    $rawExceptionDetail = 'cURL error 28: RAW_NETWORK_SOCKET_DETAIL';

    Http::fake([
        'https://generativelanguage.googleapis.com/*' => function () use ($rawExceptionDetail): never {
            throw new ConnectionException($rawExceptionDetail);
        },
    ]);

    $logged = [];
    Log::listen(function ($event) use (&$logged): void {
        $logged[] = $event->message.' '.json_encode($event->context);
    });

    Livewire::test(AiSettingsComponent::class)
        ->set('apiKey', $typedKey)
        ->call('testConnection')
        ->assertOk()
        ->assertSee('Could not reach Google Gemini.')
        ->assertSet('apiKey', $typedKey)
        ->assertDontSee($rawExceptionDetail);

    foreach ($logged as $entry) {
        expect($entry)->not->toContain($typedKey);
    }
});

it('handles model not found and provider quota responses with fixed messages without leaking raw provider details', function (int $status, string $rawLeak, string $expectedMessage) {
    $owner = User::factory()->create(['email' => 'owner@example.com', 'email_verified_at' => now()]);
    allowCeUser($owner);
    $this->actingAs($owner);

    $typedKey = 'fake-key-status-'.$status;

    Http::fake([
        'https://generativelanguage.googleapis.com/*' => Http::response([
            'error' => [
                'code' => $status,
                'message' => $rawLeak,
            ],
        ], $status),
    ]);

    Livewire::test(AiSettingsComponent::class)
        ->set('apiKey', $typedKey)
        ->call('testConnection')
        ->assertOk()
        ->assertSee($expectedMessage)
        ->assertSet('apiKey', $typedKey)
        ->assertDontSee($rawLeak);

    Http::assertSentCount(1);
})->with([
    'model not found' => [404, 'RAW_MODEL_NOT_FOUND_UPSTREAM_DETAIL', 'Model was not found.'],
    'quota exceeded' => [429, 'RAW_QUOTA_EXCEEDED_UPSTREAM_DETAIL', 'Quota or rate limit exceeded.'],
]);

it('rate limits testConnection to 5 attempts per minute and sends no further HTTP requests', function () {
    $owner = User::factory()->create(['email' => 'owner@example.com', 'email_verified_at' => now()]);
    allowCeUser($owner);
    $this->actingAs($owner);

    Http::fake([
        'https://generativelanguage.googleapis.com/*' => Http::response(fakeGeminiTestOkResponse(), 200),
    ]);

    $component = Livewire::test(AiSettingsComponent::class);

    for ($i = 1; $i <= 5; $i++) {
        $key = 'fake-key-ratelimit-000'.$i;
        $component
            ->set('apiKey', $key)
            ->call('testConnection')
            ->assertOk()
            ->assertSee('Connection succeeded.')
            ->assertSet('apiKey', $key);
    }

    Http::assertSentCount(5);

    // 6th call within the same minute must be rate-limited without sending an outbound request
    $component
        ->set('apiKey', 'fake-key-ratelimit-0006')
        ->call('testConnection')
        ->assertOk()
        ->assertDontSee('Connection succeeded.')
        ->assertSee('Too many attempts')
        ->assertSet('apiKey', 'fake-key-ratelimit-0006');

    Http::assertSentCount(5);
});

it('tests the default model when the owner clears a saved custom model', function () {
    $owner = User::factory()->create(['email' => 'owner@example.com', 'email_verified_at' => now()]);
    allowCeUser($owner);
    $this->actingAs($owner);

    app(\App\Services\Ai\AiSettings::class)->saveGemini('fake-key-model-0001', 'custom-model-1');

    Http::fake([
        'https://generativelanguage.googleapis.com/*' => Http::response(fakeGeminiTestOkResponse(), 200),
    ]);

    Livewire::test(AiSettingsComponent::class)
        ->assertSet('model', 'custom-model-1')
        ->set('model', '')
        ->call('testConnection')
        ->assertSee('Connection succeeded.');

    Http::assertSentCount(1);
    Http::assertSent(fn ($request) => str_contains($request->url(), config('tagging.model'))
        && ! str_contains($request->url(), 'custom-model-1'));
});
