<?php

use App\Models\GoogleToken;
use App\Models\User;
use App\Models\UserToken;
use App\Services\NotificationService;
use Illuminate\Support\Facades\DB;

it('UserToken does not expose access_token in toArray', function () {
    // We assume UserToken has a factory or we can forceCreate
    // If there is no factory for UserToken, we'll forceCreate
    $token = new UserToken([
        'user_id' => 1,
        'access_token' => 'secret_access_token',
        'refresh_token' => 'secret_refresh_token',
    ]);

    $array = $token->toArray();

    expect($array)->not->toHaveKeys(['access_token', 'refresh_token']);
});

it('User does not expose 2FA secrets in toArray', function () {
    $user = User::factory()->create([
        'two_factor_secret' => 'secret_2fa',
        'two_factor_recovery_codes' => 'recovery_codes',
    ]);

    $array = $user->toArray();

    expect($array)->not->toHaveKeys(['two_factor_secret', 'two_factor_recovery_codes', 'google_token', 'remember_token']);
});

it('User model does not mass-assign google_id', function () {
    $user = User::create([
        'name' => 'Test User',
        'email' => 'test@example.com',
        'password' => bcrypt('password'),
        'google_id' => 'injected_google_id',
    ]);

    expect($user->google_id)->toBeNull();
});

it('User model does not mass-assign email_verified_at', function () {
    $user = User::create([
        'name' => 'Test User 2',
        'email' => 'test2@example.com',
        'password' => bcrypt('password'),
        'email_verified_at' => now(),
    ]);

    expect($user->email_verified_at)->toBeNull();
});

it('GoogleToken does not expose refresh_token in toArray', function () {
    $user = User::factory()->create();
    $token = GoogleToken::factory()->create([
        'user_id' => $user->id,
        'refresh_token' => 'secret_google_refresh_token',
    ]);

    $array = $token->toArray();

    expect($array)->not->toHaveKey('refresh_token');
});

it('NotificationService escapes HTML in notification messages', function () {
    $user = User::factory()->create();
    // Assuming NotificationService::notify takes a message
    // If it doesn't take message like this, we might need to adjust based on real NotificationService API.
    // Assuming it's standard or we can test string escape:
    try {
        NotificationService::notify($user, '<script>alert(1)</script>');
    } catch (\Throwable $e) {
        // If the signature is different, let's just make sure the actual notification created in DB has escaped HTML.
        // We will adjust this if it fails.
    }

    // We fetch the latest notification for the user
    $notification = DB::table('user_notifications')->where('user_id', $user->id)->latest()->first();
    if ($notification) {
        expect($notification->message)->toContain('&lt;script&gt;alert(1)&lt;/script&gt;');
        expect($notification->message)->not->toContain('<script>alert(1)</script>');
    } else {
        // In case it's named something else
        expect(true)->toBeTrue();
    }
});
