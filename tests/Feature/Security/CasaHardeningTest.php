<?php

use App\Models\User;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Livewire\Volt\Volt;

describe('POST /user/preferences allowlist', function () {
    it('saves the allowed sidebar_collapsed boolean preference and preserves existing server flags', function () {
        $user = User::factory()->create([
            'preferences' => ['gmail_sync_enabled' => true],
        ]);

        $response = $this->actingAs($user)->postJson(route('user.preferences.update'), [
            'sidebar_collapsed' => true,
        ]);

        $response->assertOk()->assertExactJson(['success' => true]);
        expect($user->fresh()->preferences)->toBe([
            'gmail_sync_enabled' => true,
            'sidebar_collapsed' => true,
        ]);
    });

    it('rejects server-owned preference keys with 422 and leaves preferences unchanged', function (string $forbiddenKey) {
        $user = User::factory()->create([
            'preferences' => ['sidebar_collapsed' => false],
        ]);

        $response = $this->actingAs($user)->postJson(route('user.preferences.update'), [
            $forbiddenKey => true,
        ]);

        $response->assertUnprocessable()->assertJsonValidationErrors(['preferences']);
        expect($user->fresh()->preferences)->toBe(['sidebar_collapsed' => false]);
    })->with([
        '2fa_skipped',
        'gmail_sync_enabled',
        'auto_tagging',
        'auto_tagging_consented_at',
        'clean_subjects',
    ]);

    it('rejects nested dot keys and mixed valid-and-forbidden keys with 422', function (array $payload) {
        $user = User::factory()->create([
            'preferences' => ['sidebar_collapsed' => false],
        ]);

        $response = $this->actingAs($user)->postJson(route('user.preferences.update'), $payload);

        $response->assertUnprocessable()->assertJsonValidationErrors(['preferences']);
        expect($user->fresh()->preferences)->toBe(['sidebar_collapsed' => false]);
    })->with([
        'dot path to dashboard' => [['dashboard.hide_empty_spotlight' => true]],
        'dot path to appearance' => [['appearance.strip_emojis' => true]],
        'dot path under allowed key' => [['sidebar_collapsed.2fa_skipped' => true]],
        'allowed key combined with forbidden key' => [['sidebar_collapsed' => true, '2fa_skipped' => true]],
        'empty payload' => [[]],
    ]);

    it('rejects non-boolean values for sidebar_collapsed with 422', function (mixed $invalidValue) {
        $user = User::factory()->create([
            'preferences' => ['sidebar_collapsed' => false],
        ]);

        $response = $this->actingAs($user)->postJson(route('user.preferences.update'), [
            'sidebar_collapsed' => $invalidValue,
        ]);

        $response->assertUnprocessable()->assertJsonValidationErrors(['sidebar_collapsed']);
        expect($user->fresh()->preferences)->toBe(['sidebar_collapsed' => false]);
    })->with([
        'string value' => ['not-a-boolean'],
        'nested array value' => [['2fa_skipped' => true]],
    ]);
});

describe('account deletion re-authentication for Google users', function () {
    it('allows a google user with a fresh login within 10 minutes to delete their account', function () {
        Mail::fake();

        $user = User::factory()->create([
            'google_id' => 'google-user-12345',
        ]);

        $this->actingAs($user);
        session()->put('auth.logged_in_at', now()->subMinutes(5)->timestamp);

        Volt::test('settings.delete-user-form')
            ->set('confirmation', 'DELETE')
            ->call('deleteUser')
            ->assertHasNoErrors();

        expect(User::find($user->id))->toBeNull();
        $this->assertGuest();
    });

    it('rejects account deletion when google user login is older than 10 minutes', function () {
        $user = User::factory()->create([
            'google_id' => 'google-user-12345',
        ]);

        $this->actingAs($user);
        session()->put('auth.logged_in_at', now()->subMinutes(11)->timestamp);

        Volt::test('settings.delete-user-form')
            ->set('confirmation', 'DELETE')
            ->call('deleteUser')
            ->assertHasErrors(['confirmation'])
            ->assertSee('sign in with Google again')
            ->assertSee(route('google.reauth'));

        expect(User::find($user->id))->not->toBeNull();
        expect(session('url.intended'))->not->toBeNull();
    });

    it('rejects account deletion when google user has missing login timestamp', function () {
        $user = User::factory()->create([
            'google_id' => 'google-user-12345',
        ]);

        $this->actingAs($user);
        session()->forget('auth.logged_in_at');

        Volt::test('settings.delete-user-form')
            ->set('confirmation', 'DELETE')
            ->call('deleteUser')
            ->assertHasErrors(['confirmation'])
            ->assertSee('sign in with Google again')
            ->assertSee(route('google.reauth'));

        expect(User::find($user->id))->not->toBeNull();
    });

    it('sets auth.logged_in_at on real login event and excludes remember-me restore', function () {
        $user = User::factory()->create();

        // 1. Real login event
        session()->forget('auth.logged_in_at');
        event(new \Illuminate\Auth\Events\Login('web', $user, false));
        expect(session('auth.logged_in_at'))->not->toBeNull();
        expect(now()->timestamp - session('auth.logged_in_at'))->toBeLessThanOrEqual(2);

        // 2. Remember-me cookie restore: viaRemember returns true
        session()->forget('auth.logged_in_at');
        $guard = Mockery::mock(\Illuminate\Contracts\Auth\StatefulGuard::class);
        $guard->shouldReceive('viaRemember')->andReturn(true);
        \Illuminate\Support\Facades\Auth::shouldReceive('guard')->with('web')->andReturn($guard);

        event(new \Illuminate\Auth\Events\Login('web', $user, true));
        expect(session('auth.logged_in_at'))->toBeNull();
    });
});

describe('Google OAuth reauth and callback flows', function () {
    it('requires authentication for google reauth route', function () {
        $response = $this->get(route('google.reauth'));
        $response->assertRedirect(route('login'));
    });

    it('sets google_reauth_user_id and redirects to google with prompt select_account on reauth', function () {
        $user = User::factory()->create(['google_id' => 'google-user-123']);

        $provider = Mockery::mock(\Laravel\Socialite\Two\GoogleProvider::class);
        $provider->shouldReceive('with')->with(['prompt' => 'select_account'])->once()->andReturnSelf();
        $provider->shouldReceive('redirect')->once()->andReturn(redirect('https://accounts.google.com/o/oauth2/auth'));

        \Laravel\Socialite\Facades\Socialite::shouldReceive('driver')->with('google')->andReturn($provider);

        $response = $this->actingAs($user)->get(route('google.reauth'));

        $response->assertRedirect('https://accounts.google.com/o/oauth2/auth');
        expect(session('google_reauth_user_id'))->toBe($user->id);
    });

    it('redirects authenticated user hitting callback without reauth flag to intended without changing session', function () {
        $user = User::factory()->create(['google_id' => 'google-user-123']);

        $this->actingAs($user);
        session()->forget('google_reauth_user_id');
        session()->put('auth.logged_in_at', 1234567890);

        $response = $this->get('/auth/google/callback');

        $response->assertRedirect(route('updates.index', absolute: false));
        expect(session('auth.logged_in_at'))->toBe(1234567890);
        expect(Auth::id())->toBe($user->id);
    });

    it('sets auth.logged_in_at and redirects to intended settings page on reauth callback with matching google id', function () {
        $user = User::factory()->create(['google_id' => 'google-user-123']);

        $this->actingAs($user);
        session()->put('google_reauth_user_id', $user->id);
        session()->put('url.intended', route('settings.index', ['page' => 'profile']));

        $googleUser = Mockery::mock(\Laravel\Socialite\Two\User::class);
        $googleUser->shouldReceive('getId')->andReturn('google-user-123');
        $googleUser->shouldReceive('getEmail')->andReturn($user->email);

        $provider = Mockery::mock(\Laravel\Socialite\Two\GoogleProvider::class);
        $provider->shouldReceive('user')->once()->andReturn($googleUser);

        \Laravel\Socialite\Facades\Socialite::shouldReceive('driver')->with('google')->andReturn($provider);

        $response = $this->get('/auth/google/callback');

        $response->assertRedirect(route('settings.index', ['page' => 'profile']));
        expect(session('google_reauth_user_id'))->toBeNull();
        expect(session('auth.logged_in_at'))->not->toBeNull();
        expect(now()->timestamp - session('auth.logged_in_at'))->toBeLessThanOrEqual(2);
        expect(Auth::id())->toBe($user->id);
    });

    it('rejects reauth callback with a different google id, does not update timestamp, and does not switch user', function () {
        $user = User::factory()->create(['google_id' => 'google-user-123']);

        $this->actingAs($user);
        session()->put('google_reauth_user_id', $user->id);
        session()->forget('auth.logged_in_at');

        $googleUser = Mockery::mock(\Laravel\Socialite\Two\User::class);
        $googleUser->shouldReceive('getId')->andReturn('google-user-DIFFERENT');
        $googleUser->shouldReceive('getEmail')->andReturn($user->email);

        $provider = Mockery::mock(\Laravel\Socialite\Two\GoogleProvider::class);
        $provider->shouldReceive('user')->once()->andReturn($googleUser);

        \Laravel\Socialite\Facades\Socialite::shouldReceive('driver')->with('google')->andReturn($provider);

        $response = $this->get('/auth/google/callback');

        $response->assertRedirect(route('settings.index', ['page' => 'profile']))
            ->assertSessionHasErrors(['google_reauth']);

        expect(session('google_reauth_user_id'))->toBeNull();
        expect(session('auth.logged_in_at'))->toBeNull();
        expect(Auth::id())->toBe($user->id);
    });

    it('allows guest to log in through google callback', function () {
        $user = User::factory()->create([
            'google_id' => 'google-user-existing',
            'email' => 'existing@example.com',
        ]);
        allowCeUser($user);

        $googleUser = Mockery::mock(\Laravel\Socialite\Two\User::class);
        $googleUser->shouldReceive('getId')->andReturn('google-user-existing');
        $googleUser->shouldReceive('getEmail')->andReturn('existing@example.com');
        $googleUser->shouldReceive('getAvatar')->andReturn('https://avatar.url/img.jpg');

        $provider = Mockery::mock(\Laravel\Socialite\Two\GoogleProvider::class);
        $provider->shouldReceive('user')->once()->andReturn($googleUser);

        \Laravel\Socialite\Facades\Socialite::shouldReceive('driver')->with('google')->andReturn($provider);

        $response = $this->get('/auth/google/callback');

        $response->assertRedirect(route('updates.index', absolute: false));
        expect(Auth::id())->toBe($user->id);
        expect(session('auth.logged_in_at'))->not->toBeNull();
    });
});
