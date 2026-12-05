<?php

namespace App\Livewire\Settings;

use App\Services\Ce\CeUpdateService;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Component;
use Throwable;

class SystemUpdate extends Component
{
    public ?string $errorMessage = null;

    public ?string $flashMessage = null;

    public function mount(): void
    {
        $this->authorizeCeAdmin();
    }

    public function refreshStatus(): void
    {
        $this->authorizeCeAdmin();
        $this->errorMessage = null;
    }

    public function checkNow(CeUpdateService $updateService): void
    {
        $this->authorizeCeAdmin();
        $this->errorMessage = null;
        $this->flashMessage = null;

        $result = $updateService->checkRemoteVersion();

        if ($result === null) {
            $this->errorMessage = 'Could not reach the release manifest. Existing cached status was kept.';

            return;
        }

        $this->flashMessage = $updateService->isUpdateAvailable()
            ? "Version {$result['version']} is ready to install."
            : 'You are running the latest version.';
    }

    public function triggerUpdate(CeUpdateService $updateService): void
    {
        $this->authorizeCeAdmin();
        $this->errorMessage = null;
        $this->flashMessage = null;

        $latest = $updateService->cachedRelease();

        if ($latest === null || ! $updateService->isUpdateAvailable()) {
            $this->errorMessage = 'No newer release is currently available to install.';

            return;
        }

        try {
            $updateService->requestUpdate($latest['version']);
        } catch (Throwable $e) {
            $this->errorMessage = $e->getMessage();

            return;
        }

        $this->flashMessage = "Update to {$latest['version']} queued for the updater service.";
    }

    #[Computed]
    public function currentVersion(): string
    {
        return app(CeUpdateService::class)->currentVersion();
    }

    #[Computed]
    public function currentCommit(): string
    {
        return app(CeUpdateService::class)->currentCommit();
    }

    /**
     * @return array{version: string, digest: string, notes_url: string, checked_at: string}|null
     */
    #[Computed]
    public function latestRelease(): ?array
    {
        return app(CeUpdateService::class)->cachedRelease();
    }

    #[Computed]
    public function updateAvailable(): bool
    {
        return app(CeUpdateService::class)->isUpdateAvailable();
    }

    #[Computed]
    public function safeNotesUrl(): ?string
    {
        return app(CeUpdateService::class)->resolveSafeNotesUrl($this->latestRelease);
    }

    /**
     * @return array<string, mixed>|null
     */
    #[Computed]
    public function status(): ?array
    {
        return app(CeUpdateService::class)->relevantStatus();
    }

    #[Computed]
    public function isPendingRequest(): bool
    {
        return app(CeUpdateService::class)->hasPendingRequest();
    }

    #[Computed]
    public function isActive(): bool
    {
        return app(CeUpdateService::class)->isUpdateActive();
    }

    private function authorizeCeAdmin(): void
    {
        abort_unless(Gate::allows('ce-admin'), 403);
    }

    public function render()
    {
        return view('livewire.settings.system-update');
    }
}
