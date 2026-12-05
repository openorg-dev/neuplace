<?php

use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Laravel\Socialite\Facades\Socialite;

it('grants ce-admin gate only to the first CE_ALLOWED_EMAILS address', function () {
    $owner = User::factory()->create(['email' => 'owner@example.com']);
    $member = User::factory()->create(['email' => 'member@example.com']);

    config([
        'neuplace.ce.allowed_emails' => ['owner@example.com', 'member@example.com'],
        'neuplace.ce.owner_email' => 'owner@example.com',
    ]);

    expect(Gate::forUser($owner)->allows('ce-admin'))->toBeTrue()
        ->and(Gate::forUser($member)->allows('ce-admin'))->toBeFalse();

    config([
        'neuplace.ce.allowed_emails' => [],
        'neuplace.ce.owner_email' => null,
    ]);
    expect(Gate::forUser($owner)->allows('ce-admin'))->toBeFalse();
});

it('renders only Google sign-in on login page in CE mode', function () {
    config(['neuplace.ce.allowed_emails' => ['owner@example.com']]);

    $html = $this->get('/login')->assertOk()->getContent();

    expect($html)
        ->toContain(route('google.login'))
        ->not->toContain('wire:submit="login"')
        ->not->toContain('Forgot your password?')
        ->not->toContain('Sign up');
});

it('enforces CE_ALLOWED_EMAILS fail-closed on Google login, reauth, and active web sessions', function () {
    $currentGoogleUser = null;
    $provider = Mockery::mock(\Laravel\Socialite\Two\GoogleProvider::class);
    $provider->shouldReceive('user')->andReturnUsing(function () use (&$currentGoogleUser) {
        return $currentGoogleUser;
    });
    Socialite::shouldReceive('driver')->with('google')->andReturn($provider);

    $mockGoogle = function (string $id, string $email) use (&$currentGoogleUser) {
        $googleUser = Mockery::mock(\Laravel\Socialite\Two\User::class);
        $googleUser->shouldReceive('getId')->andReturn($id);
        $googleUser->shouldReceive('getEmail')->andReturn($email);
        $googleUser->shouldReceive('getName')->andReturn('Test User');
        $googleUser->shouldReceive('getAvatar')->andReturn('https://example.test/avatar.png');
        $currentGoogleUser = $googleUser;
    };

    // 1. Empty allowlist denies access fail-closed
    allowCeUser();
    $mockGoogle('g-owner', 'owner@example.com');
    $this->get('/auth/google/callback')->assertRedirect(route('login'))->assertSessionHasErrors('email');
    expect(User::count())->toBe(0);

    // 2. Unlisted email cannot create account
    allowCeUser('owner@example.com');
    $mockGoogle('g-stranger', 'stranger@example.com');
    $this->get('/auth/google/callback')->assertRedirect(route('login'))->assertSessionHasErrors('email');
    expect(User::count())->toBe(0);

    // 3. Allowed email (with mixed case/spaces from Google) creates normalized user
    $mockGoogle('g-owner', ' Owner@Example.com ');
    $this->get('/auth/google/callback')->assertRedirect(route('welcome'));
    $owner = User::where('google_id', 'g-owner')->first();
    expect($owner)->not->toBeNull()
        ->and($owner->email)->toBe('owner@example.com')
        ->and(Auth::id())->toBe($owner->id);

    // 4. Removing user from allowlist logs them out on next web request via EnsureAllowedCeEmail
    allowCeUser('other@example.com');
    $this->get('/settings/viewer')->assertRedirect(route('login'))->assertSessionHasErrors('email');
    $this->assertGuest();

    // 5. Removed user cannot reauth either
    $this->actingAs($owner);
    session()->put('google_reauth_user_id', $owner->id);
    $this->get('/auth/google/callback')->assertRedirect(route('login'))->assertSessionHasErrors('email');
    $this->assertGuest();
});

it('updates normalized email for an existing google_id user in CE and rejects colliding email changes', function () {
    $currentGoogleUser = null;
    $provider = Mockery::mock(\Laravel\Socialite\Two\GoogleProvider::class);
    $provider->shouldReceive('user')->andReturnUsing(function () use (&$currentGoogleUser) {
        return $currentGoogleUser;
    });
    Socialite::shouldReceive('driver')->with('google')->andReturn($provider);

    $mockGoogle = function (string $id, string $email) use (&$currentGoogleUser) {
        $googleUser = Mockery::mock(\Laravel\Socialite\Two\User::class);
        $googleUser->shouldReceive('getId')->andReturn($id);
        $googleUser->shouldReceive('getEmail')->andReturn($email);
        $googleUser->shouldReceive('getName')->andReturn('Test User');
        $googleUser->shouldReceive('getAvatar')->andReturn('https://example.test/avatar.png');
        $currentGoogleUser = $googleUser;
    };

    $owner = User::factory()->create([
        'google_id' => 'g-sync',
        'email' => 'OldOwner@Example.com',
    ]);

    allowCeUser('newowner@example.com');
    $mockGoogle('g-sync', ' NewOwner@Example.com ');
    $this->get('/auth/google/callback')->assertRedirect(route('updates.index', absolute: false));

    expect($owner->fresh()->email)->toBe('newowner@example.com')
        ->and(Auth::id())->toBe($owner->id);
    $this->get('/settings/viewer')->assertOk();

    // Collision: another account already owns the new allowed email -> reject cleanly
    $this->post('/logout');
    $otherUser = User::factory()->create([
        'google_id' => 'g-other',
        'email' => 'taken@example.com',
    ]);
    allowCeUser('taken@example.com');
    $mockGoogle('g-sync', 'taken@example.com');

    $this->get('/auth/google/callback')
        ->assertRedirect(route('login'))
        ->assertSessionHasErrors('email');

    expect($owner->fresh()->email)->toBe('newowner@example.com')
        ->and($otherUser->fresh()->email)->toBe('taken@example.com')
        ->and(Auth::guest())->toBeTrue();
});
