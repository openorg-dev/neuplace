<?php

use App\Http\Middleware\SecurityHeaders;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Http\Request;
use Illuminate\Session\TokenMismatchException;

beforeEach(function () {
    config([
        'csp.enabled' => true,
        'csp.enabled_while_hot_reloading' => true,
    ]);
});

it('includes HSTS when app.url is HTTPS and omits HSTS over plain HTTP', function () {
    config(['app.url' => 'https://example.com']);
    $httpsResponse = $this->get('/login');
    $httpsResponse->assertOk();
    $httpsResponse->assertHeader('Strict-Transport-Security', 'max-age=31536000; includeSubDomains; preload');
    $httpsResponse->assertHeader('X-Frame-Options', 'SAMEORIGIN');
    $httpsResponse->assertHeader('X-Content-Type-Options', 'nosniff');
    $httpsResponse->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
    $httpsResponse->assertHeader('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');
    $httpsResponse->assertHeaderMissing('X-Powered-By');

    config(['app.url' => 'http://localhost']);
    $httpResponse = $this->get('/login');
    $httpResponse->assertOk();
    $httpResponse->assertHeaderMissing('Strict-Transport-Security');
});

it('removes X-Powered-By header in SecurityHeaders middleware', function () {
    $middleware = new SecurityHeaders;
    $request = Request::create('/login', 'GET');

    $response = $middleware->handle($request, function () {
        return response('ok', 200, ['X-Powered-By' => 'PHP/8.4.27']);
    });

    expect($response->headers->has('X-Powered-By'))->toBeFalse();
});

it('sets hardened Content-Security-Policy with form-action, narrowed connect-src, and no Google Fonts', function () {
    config([
        'reverb.apps.apps.0.options.host' => 'example.com',
        'reverb.apps.apps.0.options.scheme' => 'https',
        'reverb.apps.apps.0.options.port' => 443,
    ]);

    $response = $this->get('/login');

    $response->assertOk();
    $csp = (string) $response->headers->get('Content-Security-Policy');

    expect($csp)
        ->not->toBeEmpty()
        ->toContain('nonce-')
        ->toContain("form-action 'self' https://accounts.google.com")
        ->toContain("connect-src 'self' wss://example.com")
        ->not->toContain('fonts.googleapis.com')
        ->not->toContain('fonts.gstatic.com');

    // Verify connect-src does not contain bare wss: or https: scheme wildcards
    preg_match('/connect-src\s+([^;]+)/', $csp, $matches);
    $connectTokens = preg_split('/\s+/', trim($matches[1] ?? '')) ?: [];

    expect($connectTokens)
        ->not->toContain('wss:')
        ->not->toContain('https:');
});

it('rejects unauthenticated non-JS POST fallbacks to /login without processing credentials', function () {
    // /login has no @csrf field in the Livewire form, so outside unit tests ValidateCsrfToken rejects POST /login with TokenMismatchException (419)
    $csrfMiddleware = new class(app(), app('encrypter')) extends ValidateCsrfToken
    {
        protected function runningUnitTests(): bool
        {
            return false;
        }
    };

    $request = Request::create('/login', 'POST', [
        'email' => 'test@example.com',
        'password' => 'Secret123!',
    ]);
    $request->setLaravelSession(app('session.store'));

    expect(fn () => $csrfMiddleware->handle($request, fn () => response('ok')))
        ->toThrow(TokenMismatchException::class);
    $this->assertGuest();
});

it('adds security headers to router error responses', function (string $method, string $path, int $status) {
    $response = $this->call($method, $path);

    $response->assertStatus($status);
    expect($response->headers->has('Content-Security-Policy'))->toBeTrue();
    $response->assertHeader('X-Content-Type-Options', 'nosniff');
    $response->assertHeaderMissing('X-Powered-By');
})->with([
    'method not allowed' => ['POST', '/up', 405],
    'not found' => ['GET', '/this-route-does-not-exist', 404],
]);

it('renders login page without Google Fonts links', function () {
    $html = $this->get('/login')->assertOk()->getContent();

    expect($html)
        ->not->toContain('fonts.googleapis.com')
        ->not->toContain('fonts.gstatic.com');
});
