<?php

declare(strict_types=1);

use App\Exceptions\GoogleAuthException;
use App\Exceptions\GoogleReconnectRequiredException;
use App\Models\ExtractedEmail;
use App\Models\Source;
use App\Models\User;
use App\Services\EmailExtractionService;
use App\Support\EmailRenderUrl;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->source = Source::factory()->create();
});

it('renders error page with reconnect link and iframe-resize when fetch throws GoogleReconnectRequiredException without caching', function () {
    $email = ExtractedEmail::factory()->create([
        'user_id' => $this->user->id,
        'source_id' => $this->source->id,
        'body' => null,
        'message_id' => 'gmail:msg_reconnect_123',
    ]);

    $service = Mockery::mock(EmailExtractionService::class);
    $service->shouldReceive('fetchEmailBodyOnDemand')
        ->once()
        ->with($this->user->id, 'gmail:msg_reconnect_123')
        ->andThrow(new GoogleReconnectRequiredException('Token expired'));
    $this->app->instance(EmailExtractionService::class, $service);

    $cacheKey = "user:{$this->user->id}:email:{$email->message_id}";
    Cache::forget($cacheKey);

    $url = EmailRenderUrl::generate($email, $this->user->id);
    $response = $this->get($url);

    $response->assertStatus(200);
    $response->assertSee("This email couldn't be loaded from Gmail.", false);
    $response->assertSee('Reconnect Google');
    // The sandboxed frame cannot navigate the top window; it asks the app via postMessage.
    $response->assertSee('data-reconnect-google', false);
    $response->assertSee("type: 'google-reconnect'", false);
    $response->assertDontSee('target="_top"', false);
    $response->assertSee('iframe-resize');
    $response->assertHeader('Content-Security-Policy');

    // Confirm exception was not cached
    expect(Cache::has($cacheKey))->toBeFalse();
});

it('renders error page without reconnect link when fetch returns null', function () {
    $email = ExtractedEmail::factory()->create([
        'user_id' => $this->user->id,
        'source_id' => $this->source->id,
        'body' => null,
        'message_id' => 'gmail:msg_null_123',
    ]);

    $service = Mockery::mock(EmailExtractionService::class);
    $service->shouldReceive('fetchEmailBodyOnDemand')
        ->once()
        ->with($this->user->id, 'gmail:msg_null_123')
        ->andReturnNull();
    $this->app->instance(EmailExtractionService::class, $service);

    $url = EmailRenderUrl::generate($email, $this->user->id);
    $response = $this->get($url);

    $response->assertStatus(200);
    $response->assertSee("This email couldn't be loaded from Gmail.", false);
    $response->assertSee('iframe-resize');
    $response->assertDontSee('Reconnect Google');
    $response->assertDontSee(route('google.connect'));
    $response->assertHeader('Content-Security-Policy');
});

it('renders error page without reconnect link when fetch throws GoogleAuthException', function () {
    $email = ExtractedEmail::factory()->create([
        'user_id' => $this->user->id,
        'source_id' => $this->source->id,
        'body' => null,
        'message_id' => 'gmail:msg_auth_123',
    ]);

    $service = Mockery::mock(EmailExtractionService::class);
    $service->shouldReceive('fetchEmailBodyOnDemand')
        ->once()
        ->with($this->user->id, 'gmail:msg_auth_123')
        ->andThrow(new GoogleAuthException('Missing refresh token'));
    $this->app->instance(EmailExtractionService::class, $service);

    $cacheKey = "user:{$this->user->id}:email:{$email->message_id}";
    Cache::forget($cacheKey);

    $url = EmailRenderUrl::generate($email, $this->user->id);
    $response = $this->get($url);

    $response->assertStatus(200);
    $response->assertSee("This email couldn't be loaded from Gmail.", false);
    $response->assertSee('iframe-resize');
    $response->assertDontSee('Reconnect Google');
    $response->assertHeader('Content-Security-Policy');

    expect(Cache::has($cacheKey))->toBeFalse();
});

it('renders normal email content on happy path when body is in DB', function () {
    $email = ExtractedEmail::factory()->create([
        'user_id' => $this->user->id,
        'source_id' => $this->source->id,
        'body' => '<p>Existing body content</p>',
        'message_id' => 'gmail:msg_happy_db',
    ]);

    $url = EmailRenderUrl::generate($email, $this->user->id);
    $response = $this->get($url);

    $response->assertStatus(200);
    $response->assertSee('Existing body content');
    $response->assertDontSee("This email couldn't be loaded from Gmail.");
});

it('renders normal email content on happy path when fetched on demand', function () {
    $email = ExtractedEmail::factory()->create([
        'user_id' => $this->user->id,
        'source_id' => $this->source->id,
        'body' => null,
        'message_id' => 'gmail:msg_happy_fetch',
    ]);

    $service = Mockery::mock(EmailExtractionService::class);
    $service->shouldReceive('fetchEmailBodyOnDemand')
        ->once()
        ->with($this->user->id, 'gmail:msg_happy_fetch')
        ->andReturn('<p>Fetched content from Gmail</p>');
    $this->app->instance(EmailExtractionService::class, $service);

    $url = EmailRenderUrl::generate($email, $this->user->id);
    $response = $this->get($url);

    $response->assertStatus(200);
    $response->assertSee('Fetched content from Gmail');
    $response->assertDontSee("This email couldn't be loaded from Gmail.");
});
