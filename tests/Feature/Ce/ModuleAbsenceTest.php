<?php

use App\Cloud\CloudServiceProvider;
use App\Contracts\Entitlements;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;

uses(RefreshDatabase::class);

it('does not load Cloud module or removed package service providers', function () {
    expect(class_exists(CloudServiceProvider::class))->toBeFalse();

    $providers = array_keys(app()->getLoadedProviders());
    foreach (['Sentry\\', 'Danestves\\', 'NotificationChannels\\'] as $prefix) {
        foreach ($providers as $provider) {
            expect($provider)->not->toContain($prefix);
        }
    }
});

it('does not register Cloud or password auth routes in CE build', function () {
    foreach ([
        'register',
        'password.request',
        'password.email',
        'password.reset',
        'password.update',
        'verification.notice',
        'verification.verify',
        'verification.send',
        'two-factor.login',
        'polar.webhook',
        'telegram.webhook',
    ] as $routeName) {
        expect(Route::has($routeName))->toBeFalse("Route [{$routeName}] must not exist in CE");
    }

    foreach (['/register', '/forgot-password', '/reset-password/tok', '/ops/health', '/polar/webhook'] as $path) {
        $this->get($path)->assertNotFound();
    }
});

it('does not migrate Cloud Polar or announcement tables in CE build', function () {
    foreach (['polar_subscriptions', 'polar_orders', 'polar_customers', 'system_announcements'] as $table) {
        expect(Schema::hasTable($table))->toBeFalse("Table [{$table}] must not exist in CE");
    }
});

it('grants full Pro entitlements without billing in CE build', function () {
    $user = User::factory()->create(['created_at' => now()->subYears(2)]);
    $entitlements = app(Entitlements::class);

    expect($entitlements->canSync($user))->toBeTrue()
        ->and($entitlements->canAccessFeature($user, 'gmail_sync'))->toBeTrue()
        ->and($entitlements->canAccessFeature($user, 'youtube_sync'))->toBeTrue();
});

it('serves core pages and blocks subscription settings page in CE build', function () {
    $user = User::factory()->create(['email_verified_at' => now()]);
    allowCeUser($user);

    $this->get('/login')->assertOk();

    $this->actingAs($user);
    $this->get('/updates')->assertOk();
    $this->get('/settings/profile')->assertOk();
    $this->get('/settings/content')->assertOk();
    $this->get('/settings/password')->assertNotFound();
    $this->get('/settings/security')->assertNotFound();
    $this->get('/settings/subscription')->assertNotFound();

    $viewerHtml = $this->get('/settings/viewer')->assertOk()->getContent();
    expect($viewerHtml)
        ->not->toContain('id="subscription-billing"')
        ->not->toContain('id="two-factor-authentication"');
});

it('derives render_domain from APP_URL by default in CE build', function () {
    expect(config('services.render_domain'))->toBe(rtrim((string) config('app.url'), '/'))
        ->and(config('horizon.environments.production.supervisor-1.queue'))->toContain('icons');
});

it('ignores a leftover NEUPLACE_EDITION=cloud env value across config, code, and /login', function () {
    $previous = getenv('NEUPLACE_EDITION');
    putenv('NEUPLACE_EDITION=cloud');

    try {
        $freshConfig = require config_path('neuplace.php');
        expect($freshConfig)->not->toHaveKey('edition');

        foreach ([app_path(), config_path(), base_path('bootstrap'), base_path('routes')] as $directory) {
            $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory));
            foreach ($iterator as $file) {
                if ($file->isFile() && $file->getExtension() === 'php') {
                    expect(file_get_contents($file->getPathname()))
                        ->not->toContain('NEUPLACE_EDITION', "Unexpected NEUPLACE_EDITION reference in {$file->getPathname()}");
                }
            }
        }

        $this->get('/login')->assertOk();
    } finally {
        if ($previous === false) {
            putenv('NEUPLACE_EDITION');
        } else {
            putenv("NEUPLACE_EDITION={$previous}");
        }
    }
});

it('allows a logged-in user with null email_verified_at to access verified-middleware routes without 500', function () {
    $user = User::factory()->unverified()->create();
    allowCeUser($user);
    config(['neuplace.media_screen' => true]);

    $this->actingAs($user)
        ->get('/media')
        ->assertOk();
});
