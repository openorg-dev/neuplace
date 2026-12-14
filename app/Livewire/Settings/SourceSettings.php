<?php

declare(strict_types=1);

namespace App\Livewire\Settings;

use App\Enums\AiConnectionStatus;
use App\Enums\AiProvider;
use App\Jobs\BackfillSourceClassificationJob;
use App\Services\Ai\AiConnectionHealth;
use App\Services\Ai\AiSettings;
use App\Services\AsidePreferenceService;
use App\Traits\DispatchableNotifications;
use App\Traits\WithAuthorizationChecks;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * Source settings (currently only Auto Tagging consent).
 * Opt-in only: enabling records a consent timestamp and accepted provider for auditability.
 */
class SourceSettings extends Component
{
    use DispatchableNotifications, WithAuthorizationChecks;

    public bool $auto_tagging = false;

    public bool $showAutoTaggingModal = false;

    #[Locked]
    public ?string $modalProvider = null;

    public bool $bare = false;

    protected $rules = [
        'auto_tagging' => 'boolean',
    ];

    public function mount(): void
    {
        $this->refreshAiStatus();
    }

    #[On('ai-settings-updated')]
    public function refreshAiStatus(): void
    {
        $this->auto_tagging = (bool) (Auth::user()->preferences['auto_tagging'] ?? false);

        unset($this->activeProvider, $this->aiHealthy, $this->needsProviderConsent);
    }

    public function updated(string $property): void
    {
        $this->checkRateLimit('settings_update_sources', 30, 60);

        $this->validateOnly($property);

        // Enabling shares source data, so require explicit modal confirmation; disabling needs none.
        if ($property === 'auto_tagging' && $this->auto_tagging) {
            $this->auto_tagging = false;
            $this->openAutoTaggingModal(app(AiConnectionHealth::class), app(AiSettings::class));

            return;
        }

        $wasOn = Auth::user()->usesAutoTagging();

        $this->persist();

        if ($property === 'auto_tagging' && $wasOn) {
            // Same key as the "started" message, so the notification list never shows both.
            $this->notifyUser(
                type: 'sources.auto_tagging.stopped',
                message: 'Topics are now hidden, and new sources will not be described for you. Turn this back on to see them again.',
                dedupKey: 'sources.auto_tagging.'.Auth::id(),
            );
        }
    }

    public function openAutoTaggingModal(AiConnectionHealth $health, AiSettings $aiSettings): void
    {
        $this->resetErrorBag('modalProvider');

        if ($health->status() !== AiConnectionStatus::Healthy) {
            $this->showAutoTaggingModal = false;
            $this->auto_tagging = (bool) (Auth::user()->preferences['auto_tagging'] ?? false);

            return;
        }

        $this->modalProvider = $aiSettings->activeProvider()->value;
        $this->showAutoTaggingModal = true;
    }

    public function confirmAutoTagging(AiConnectionHealth $health, AiSettings $aiSettings): void
    {
        $this->resetErrorBag('modalProvider');

        if ($health->status() !== AiConnectionStatus::Healthy) {
            $this->showAutoTaggingModal = false;
            $this->auto_tagging = (bool) (Auth::user()->preferences['auto_tagging'] ?? false);

            return;
        }

        $active = $aiSettings->activeProvider();

        // If the owner switched providers while the modal was open, say so and ask again.
        if ($this->modalProvider !== $active->value) {
            $this->modalProvider = $active->value;
            $this->showAutoTaggingModal = true;
            $this->addError('modalProvider', 'Your AI provider is now '.$active->label().'. Turn on again to accept.');

            return;
        }

        $this->showAutoTaggingModal = false;
        $this->auto_tagging = true;
        $this->persist(
            consentedAt: now()->toIso8601String(),
            consentedProvider: $active->value,
        );

        BackfillSourceClassificationJob::dispatch(Auth::id())->onQueue('low');

        $this->notifyUser(
            type: 'sources.auto_tagging.started',
            message: 'Describing your sources. Topics will appear as they are worked out.',
            dedupKey: 'sources.auto_tagging.'.Auth::id(),
        );
    }

    public function cancelAutoTagging(): void
    {
        $this->showAutoTaggingModal = false;
        $this->modalProvider = null;
    }

    #[Computed]
    public function activeProvider(): AiProvider
    {
        return app(AiSettings::class)->activeProvider();
    }

    #[Computed]
    public function aiHealthy(): bool
    {
        return app(AiConnectionHealth::class)->status() === AiConnectionStatus::Healthy;
    }

    #[Computed]
    public function needsProviderConsent(): bool
    {
        $user = Auth::user();

        return $user !== null
            && $this->aiHealthy
            && $user->usesAutoTagging()
            && ! $user->acceptsAiProvider($this->activeProvider);
    }

    private function persist(?string $consentedAt = null, ?string $consentedProvider = null): void
    {
        $user = Auth::user();
        $preferences = $user->preferences ?? [];

        // Only the step from off to on brings Top topics back; agreeing to a new provider keeps the user's choice.
        if ($this->auto_tagging && ! ($preferences['auto_tagging'] ?? false)) {
            $preferences = app(AsidePreferenceService::class)->withWidgetEnabled($preferences, 'top_topics');
        }

        $preferences['auto_tagging'] = $this->auto_tagging;

        if ($consentedAt !== null) {
            $preferences['auto_tagging_consented_at'] = $consentedAt;
        }

        if ($consentedProvider !== null) {
            $preferences['auto_tagging_provider'] = $consentedProvider;
        }

        $user->update(['preferences' => $preferences]);

        unset($this->needsProviderConsent);

        $this->dispatch('settings-updated');
        // Refresh the aside without a page reload because topic widgets depend on auto-tagging.
        $this->dispatch('aside-preferences-updated');
        $this->dispatch('tagging-preference-changed');
    }

    public function render()
    {
        return view('livewire.settings.source-settings');
    }
}
