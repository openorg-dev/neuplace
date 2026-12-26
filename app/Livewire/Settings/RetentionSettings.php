<?php

namespace App\Livewire\Settings;

use App\Services\EntitlementService;
use App\Traits\WithAuthorizationChecks;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

class RetentionSettings extends Component
{
    use WithAuthorizationChecks;

    public $updates_days;

    public $read_days;

    public $saved_days;

    public $trash_days;

    public bool $notifyCleanup;

    protected $rules = [
        'updates_days' => 'required|in:0,7,14,30,90',
        'read_days' => 'required|in:0,7,14,30,90',
        'saved_days' => 'required|in:0,7,14,30,90',
        'trash_days' => 'required|in:0,7,14,30,90',
    ];

    public function mount()
    {
        $user = Auth::user();
        $settings = $user->getRetentionSettings();
        $entitlementService = app(EntitlementService::class);

        // Apply Entitlement Visual Fallbacks (Overrides 30/90 to 7 if Free)
        $this->updates_days = $entitlementService->retentionLimit($user, $settings['updates'] ?? 7);
        $this->read_days = $entitlementService->retentionLimit($user, $settings['read'] ?? 7);
        $this->saved_days = $entitlementService->retentionLimit($user, $settings['saved'] ?? 14, 14);
        $this->trash_days = $entitlementService->retentionLimit($user, $settings['trash_keep'] ?? 14, 14);

        $this->notifyCleanup = $user->wantsNotification('system_health.cleanup.completed');
    }

    public function updatedNotifyCleanup(bool $value)
    {
        $this->checkRateLimit('settings_update_retention', 30, 60);
        $user = Auth::user();
        $preferences = $user->preferences ?? [];
        // Using an array for the path prevents data_set from splitting the event name by dots
        data_set($preferences, ['notifications', 'system_health.cleanup.completed'], $value);
        $user->update(['preferences' => $preferences]);
    }

    public function updated($property)
    {
        $this->checkRateLimit('settings_update_retention', 30, 60);
        $this->validateOnly($property);
        $this->updateRetentionSettings();
    }

    protected function updateRetentionSettings()
    {
        $user = Auth::user();
        $entitlementService = app(EntitlementService::class);

        $retentionSettings = $user->getRetentionSettings();
        $retentionSettings['updates'] = $entitlementService->retentionLimit($user, (int) $this->updates_days);
        $retentionSettings['read'] = $entitlementService->retentionLimit($user, (int) $this->read_days);
        $retentionSettings['saved'] = $entitlementService->retentionLimit($user, (int) $this->saved_days, 14);
        $retentionSettings['trash_keep'] = $entitlementService->retentionLimit($user, (int) $this->trash_days, 14);

        // Sync back restricted values to the component state
        $this->updates_days = $retentionSettings['updates'];
        $this->read_days = $retentionSettings['read'];
        $this->saved_days = $retentionSettings['saved'];
        $this->trash_days = $retentionSettings['trash_keep'];

        $user->update([
            'retention_settings' => $retentionSettings,
        ]);

        $this->dispatch('settings-updated');
    }

    public function render()
    {
        return view('livewire.settings.retention-settings');
    }
}
