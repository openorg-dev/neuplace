<?php

namespace App\Providers;

use App\Contracts\Entitlements;
use App\Contracts\IntegrationServiceInterface;
use App\Contracts\UpdateQueryService;
use App\Listeners\InvalidateUserCaches;
use App\Models\SourceFeedback;
use App\Models\UserSourceSetting;
use App\Observers\SourceFeedbackObserver;
use App\Observers\UserSourceSettingObserver;
use App\Recon\ReconEngine;
use App\Services\Ce\CeUpdateAlertProvider;
use App\Services\DefaultIntegrationService;
use App\Services\EntitlementService;
use App\Services\GmailIntegrationService;
use App\Services\NotificationService;
use App\Services\OnboardingStatusService;
use App\Services\Search\ReminderSearchService;
use App\Services\Search\SearchService;
use App\Services\Search\SourceSearchService;
use App\Services\Search\UpdateSearchService;
use App\Services\Tagging\Contracts\SourceClassifier;
use App\Services\Tagging\PrismSourceClassifier;
use App\Services\Tagging\RandomSourceClassifier;
use App\Services\UpdateService;
use Barryvdh\Debugbar\Facades\Debugbar;
use Illuminate\Auth\Events\Login;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\Once;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;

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
            SourceClassifier::class,
            function ($app) {
                if ($app->environment('local') && config('services.source_classifier') === 'random') {
                    return $app->make(RandomSourceClassifier::class);
                }

                return $app->make(PrismSourceClassifier::class);
            },
        );

        $this->app->scoped(SearchService::class);
        $this->app->scoped(SourceSearchService::class);
        $this->app->scoped(UpdateSearchService::class);
        $this->app->scoped(ReminderSearchService::class);

        $this->app->scoped(ReconEngine::class);

        $this->app->bind(
            UpdateQueryService::class,
            UpdateService::class
        );

        $this->app->bind(
            Entitlements::class,
            fn ($app) => $app->make(EntitlementService::class)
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

        NotificationService::registerAlertProvider(
            fn ($user, NotificationService $service) => app(CeUpdateAlertProvider::class)->alerts($user, $service),
            'ce-updates',
        );

        $trustedProxies = config('neuplace.trusted_proxies');
        if ($trustedProxies !== null && $trustedProxies !== '') {
            TrustProxies::at($trustedProxies);
        } else {
            TrustProxies::flushState();
        }

        Vite::useCspNonce();

        // Prevent once()-cached values from leaking across jobs in long-running queue workers.
        Queue::looping(fn () => Once::flush());

        // Add CSP nonce support for Livewire v3 scripts.
        if (app()->bound('csp-nonce') && ! request()->hasHeader('X-Livewire-Navigate')) {
            Livewire::useScriptTagAttributes(['nonce' => app('csp-nonce')]);
            Vite::useCspNonce(app('csp-nonce'));
        }

        if (app()->environment('production') && str_starts_with((string) config('app.url'), 'https://')) {
            URL::forceScheme('https');
            $this->app['request']->server->set('HTTPS', 'on');
        }

        // Disable Debugbar on the email render route because the sandboxed iframe cannot access localStorage (SecurityError).
        if (app()->isLocal() && class_exists(Debugbar::class)) {
            if (request()->is('emails/*/render')) {
                Debugbar::disable();
            }
        }

        Event::subscribe(InvalidateUserCaches::class);

        // Send YouTube Import Completed email (Removed to reduce email fatigue)

        // Record login timestamp for re-authentication checks (excluding remember-me cookie restores)
        Event::listen(function (Login $event) {
            $guard = Auth::guard($event->guard);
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
        UserSourceSetting::observe(UserSourceSettingObserver::class);
    }
}
