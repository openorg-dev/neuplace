<?php

namespace App\Services\Ce;

use App\Models\User;
use App\Services\NotificationService;
use Illuminate\Support\Facades\Gate;

class CeUpdateAlertProvider
{
    public function __construct(
        private readonly CeUpdateService $updateService,
    ) {}

    /**
     * Build dynamic update banner alerts for the CE owner admin only.
     *
     * @return array<int, array<string, mixed>>
     */
    public function alerts(?User $user, NotificationService $service): array
    {
        if ($user === null || ! Gate::forUser($user)->allows('ce-admin')) {
            return [];
        }

        if (! $this->updateService->isUpdateAvailable()) {
            return [];
        }

        $latest = $this->updateService->cachedRelease();

        if ($latest === null) {
            return [];
        }

        $type = 'system.ce_update_available';

        return [[
            'id' => 'ce_update_available',
            'type' => $type,
            'message' => "Neuplace CE {$latest['version']} is available.",
            'meta' => [
                'description' => "Running {$this->updateService->currentVersion()}.",
                'version' => $latest['version'],
            ],
            'action_text' => 'Update',
            'action_url' => 'ui.stack.push',
            'action_params' => [
                'type' => 'list',
                'context' => 'settings',
                'title' => 'Settings',
                'icon' => 'gear-six',
                'url' => route('settings.viewer', ['page' => 'system']),
                't' => time(),
            ],
            'is_dismissible' => false,
            'ui_config' => $service->resolveUiConfig($type),
            'display_mode' => 'alert',
        ]];
    }
}
