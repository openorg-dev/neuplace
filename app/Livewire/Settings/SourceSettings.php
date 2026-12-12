<?php

declare(strict_types=1);

namespace App\Livewire\Settings;

use App\Jobs\BackfillSourceClassificationJob;
use App\Traits\DispatchableNotifications;
use App\Traits\WithAuthorizationChecks;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * Source settings (currently only Auto Tagging consent).
 * Opt-in only: enabling records a consent timestamp for auditability.
 */
class SourceSettings extends Component
{
    use DispatchableNotifications, WithAuthorizationChecks;

    public bool $auto_tagging = false;

    public bool $showAutoTaggingModal = false;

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
        $this->auto_tagging = \App\Services\Tagging\SourceClassificationDispatcher::isConfigured()
            && (bool) (Auth::user()->preferences['auto_tagging'] ?? false);
    }

    public function updated(string $property): void
    {
        $this->checkRateLimit('settings_update_sources', 30, 60);

        $this->validateOnly($property);

        // Enabling shares source data, so require explicit modal confirmation; disabling needs none.
        if ($property === 'auto_tagging' && $this->auto_tagging) {
            if (! \App\Services\Tagging\SourceClassificationDispatcher::isConfigured()) {
                $this->auto_tagging = false;

                return;
            }

            $this->auto_tagging = false;
            $this->showAutoTaggingModal = true;

            return;
        }

        $this->persist();
    }

    public function confirmAutoTagging(): void
    {
        $this->showAutoTaggingModal = false;

        if (! \App\Services\Tagging\SourceClassificationDispatcher::isConfigured()) {
            $this->auto_tagging = false;

            return;
        }

        $this->auto_tagging = true;
        $this->persist(consentedAt: now()->toIso8601String());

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
    }

    private function persist(?string $consentedAt = null): void
    {
        $user = Auth::user();
        $preferences = $user->preferences ?? [];

        $preferences['auto_tagging'] = $this->auto_tagging;

        if ($consentedAt !== null) {
            $preferences['auto_tagging_consented_at'] = $consentedAt;
        }

        $user->update(['preferences' => $preferences]);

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
