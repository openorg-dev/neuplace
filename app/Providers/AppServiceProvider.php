<?php

namespace App\Providers;

use App\Contracts\IntegrationServiceInterface;
use App\Models\SourceFeedback;
use App\Observers\SourceFeedbackObserver;
use App\Observers\UserSourceSettingObserver;
use App\Services\DefaultIntegrationService;
use App\Services\GmailIntegrationService;
use App\Services\OnboardingStatusService;
use App\Services\Search\ReminderSearchService;
use App\Services\Search\SearchService;
use App\Services\Search\SourceSearchService;
use App\Services\Search\UpdateSearchService;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(IntegrationServiceInterface::class, function () {
            $driver = config('integration.driver', 'default');

            return match ($driver) {
                'gmail' => new GmailIntegrationService,
                default => new DefaultIntegrationService,
            };
        });

        // Bound to the interface so provider comparison and test fakes can swap implementations.
        $this->app->bind(
            \App\Services\Tagging\Contracts\SourceClassifier::class,
            function ($app) {
                if ($app->environment('local') && config('services.source_classifier') === 'random') {
                    return $app->make(\App\Services\Tagging\RandomSourceClassifier::class);
                }

                return $app->make(\App\Services\Tagging\GeminiSourceClassifier::class);
            },
        );

        $this->app->scoped(SearchService::class);
        $this->app->scoped(SourceSearchService::class);
        $this->app->scoped(UpdateSearchService::class);
        $this->app->scoped(ReminderSearchService::class);

        $this->app->scoped(\App\Recon\ReconEngine::class);

        $this->app->bind(
            \App\Contracts\UpdateQueryService::class,
            \App\Services\UpdateService::class
        );

        $this->app->bind(
            \App\Contracts\Entitlements::class,
            fn ($app) => $app->make(\App\Services\EntitlementService::class)
        );
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Gate::define('ce-admin', function ($user): bool {
            $ownerEmail = config('neuplace.ce.owner_email');

            if (! is_string($ownerEmail) || $ownerEmail === '') {
                return false;
            }

            return mb_strtolower(trim((string) $user->email)) === mb_strtolower(trim($ownerEmail));
        });

        \App\Services\NotificationService::registerAlertProvider(
            fn ($user, \App\Services\NotificationService $service) => app(\App\Services\Ce\CeUpdateAlertProvider::class)->alerts($user, $service),
            'ce-updates',
        );

        $trustedProxies = config('neuplace.trusted_proxies');
        if ($trustedProxies !== null && $trustedProxies !== '') {
            \Illuminate\Http\Middleware\TrustProxies::at($trustedProxies);
        } else {
            \Illuminate\Http\Middleware\TrustProxies::flushState();
        }

        Vite::useCspNonce();

        // Prevent once()-cached values from leaking across jobs in long-running queue workers.
        \Illuminate\Support\Facades\Queue::looping(fn () => \Illuminate\Support\Once::flush());

        // Add CSP nonce support for Livewire v3 scripts.
        if (app()->bound('csp-nonce') && ! request()->hasHeader('X-Livewire-Navigate')) {
            \Livewire\Livewire::useScriptTagAttributes(['nonce' => app('csp-nonce')]);
            Vite::useCspNonce(app('csp-nonce'));
        }

        if (app()->environment('production') && str_starts_with((string) config('app.url'), 'https://')) {
            URL::forceScheme('https');
            $this->app['request']->server->set('HTTPS', 'on');
        }

        // Disable Debugbar on the email render route because the sandboxed iframe cannot access localStorage (SecurityError).
        if (app()->isLocal() && class_exists(\Barryvdh\Debugbar\Facades\Debugbar::class)) {
            if (request()->is('emails/*/render')) {
                \Barryvdh\Debugbar\Facades\Debugbar::disable();
            }
        }

        Event::subscribe(\App\Listeners\InvalidateUserCaches::class);

        // Send YouTube Import Completed email (Removed to reduce email fatigue)

        // Record login timestamp for re-authentication checks (excluding remember-me cookie restores)
        Event::listen(function (\Illuminate\Auth\Events\Login $event) {
            $guard = \Illuminate\Support\Facades\Auth::guard($event->guard);
            if (method_exists($guard, 'viaRemember') && $guard->viaRemember()) {
                return;
            }

            session()->put('auth.logged_in_at', now()->timestamp);
        });

        // Returns true if the user has already connected their Google account
        Blade::if('onboarded', function () {
            return OnboardingStatusService::hasGoogleToken();
        });

        // Returns true if the user is new and has never connected a Google account
        Blade::if('notOnboarded', function () {
            return OnboardingStatusService::isNewUser();
        });

        // Returns true if the user had previously connected a Google account,
        // but the token is now expired or invalid
        Blade::if('googleDisconnected', function () {
            return OnboardingStatusService::hasGoogleToken() && OnboardingStatusService::isGoogleTokenInvalid();
        });

        // Returns true if the user has a valid, active Google token
        Blade::if('googleConnected', function () {
            return OnboardingStatusService::isGoogleTokenValid();
        });

        SourceFeedback::observe(SourceFeedbackObserver::class);
        \App\Models\UserSourceSetting::observe(UserSourceSettingObserver::class);
    }
}
