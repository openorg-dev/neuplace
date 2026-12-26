<?php

namespace App\Livewire\Settings;

use App\Jobs\CleanExistingSubjectsJob;
use App\Services\EntitlementService;
use App\Traits\DispatchableNotifications;
use App\Traits\WithAuthorizationChecks;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

class UpdatesSettings extends Component
{
    use DispatchableNotifications, WithAuthorizationChecks;

    public $auto_read_days;

    public bool $clean_subjects;

    public bool $showCleanSubjectsModal = false;

    public bool $bare = false;

    protected $rules = [
        'auto_read_days' => 'required|in:0,3,7,14,30',
        'clean_subjects' => 'boolean',
    ];

    public function mount()
    {
        $user = Auth::user();
        $settings = $user->getRetentionSettings();
        $entitlementService = app(EntitlementService::class);

        // Apply Entitlement Visual Fallbacks (Overrides to 0 if Free)
        if ($entitlementService->canUseAutoReadUpdates($user)) {
            $this->auto_read_days = $settings['auto_read'] ?? 0;
        } else {
            $this->auto_read_days = 0; // Visually force off
        }

        $prefs = $user->preferences ?? [];
        $this->clean_subjects = $prefs['clean_subjects'] ?? false;
    }

    public function updated($property)
    {
        $this->checkRateLimit('settings_update_updates', 30, 60);

        $this->validateOnly($property);

        // Turning "Clean subjects" on also rewrites existing titles, which cannot be undone:
        // hold the switch off and ask first. Closing the modal any way leaves it off.
        if ($property === 'clean_subjects' && $this->clean_subjects) {
            $this->clean_subjects = false;
            $this->showCleanSubjectsModal = true;

            return;
        }

        $this->updateUpdatesSettings();
    }

    public function confirmCleanSubjects(): void
    {
        $this->showCleanSubjectsModal = false;
        $this->clean_subjects = true;
        $this->updateUpdatesSettings();

        CleanExistingSubjectsJob::dispatch(Auth::id());

        $this->notifyUser(
            type: 'update.clean_subjects.started',
            message: 'Cleaning your update titles...',
            dedupKey: 'update.clean_subjects.'.Auth::id(),
        );
    }

    public function cancelCleanSubjects(): void
    {
        $this->showCleanSubjectsModal = false;
    }

    protected function updateUpdatesSettings()
    {
        $user = Auth::user();
        $entitlementService = app(EntitlementService::class);

        // Update auto-read in retention settings
        $retentionSettings = $user->getRetentionSettings();
        if ($entitlementService->canUseAutoReadUpdates($user)) {
            $retentionSettings['auto_read'] = (int) $this->auto_read_days;
        } else {
            $retentionSettings['auto_read'] = 0;
            $this->auto_read_days = 0;
        }

        // Update clean_subjects in preferences
        $preferences = $user->preferences ?? [];
        $preferences['clean_subjects'] = $this->clean_subjects;

        $user->update([
            'retention_settings' => $retentionSettings,
            'preferences' => $preferences,
        ]);

        $this->dispatch('settings-updated');
    }

    public function render()
    {
        return view('livewire.settings.updates-settings');
    }
}
