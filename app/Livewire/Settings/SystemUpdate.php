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

    public bool $checkFailed = false;

    public ?string $retryMessage = null;

    public ?int $tookSeconds = null;

    public function mount(): void
    {
        $this->authorizeCeAdmin();
        $this->settleRun();
    }

    public function refreshStatus(): void
    {
        $this->authorizeCeAdmin();
        $this->errorMessage = null;
        $this->retryMessage = null;
        $this->settleRun();
    }

    public function checkNow(CeUpdateService $updateService): void
    {
        $this->authorizeCeAdmin();
        $this->errorMessage = null;
        $this->retryMessage = null;

        $this->checkFailed = $updateService->checkRemoteVersion() === null;
    }

    public function triggerUpdate(CeUpdateService $updateService): void
    {
        $this->authorizeCeAdmin();
        $this->errorMessage = null;
        $this->retryMessage = null;
        $this->checkFailed = false;
        $this->tookSeconds = null;

        $latest = $updateService->cachedRelease();

        if ($latest === null || ! $updateService->isUpdateAvailable()) {
            $this->errorMessage = 'No newer release is currently available to install.';

            return;
        }

        try {
            $updateService->requestUpdate($latest['version']);
        } catch (Throwable $e) {
            if ($updateService->isUpdateStalled()) {
                $this->retryMessage = $e->getMessage();
            } elseif (! $updateService->isUpdateActive()) {
                // Otherwise it is a duplicate click or a second tab: the status area already shows the running update.
                $this->errorMessage = $e->getMessage();
            }
        }
    }

    /**
     * Replace the request the updater did not pick up, or start again after a rejected/failed run.
     * The target is read from the cached release here, never from the browser.
     */
    public function tryAgain(CeUpdateService $updateService): void
    {
        $this->authorizeCeAdmin();
        $this->errorMessage = null;
        $this->retryMessage = null;
        $this->checkFailed = false;
        $this->tookSeconds = null;

        $latest = $updateService->cachedRelease();

        if ($latest === null) {
            $this->errorMessage = 'No newer release is currently available to install.';

            return;
        }

        try {
            if (! $updateService->replaceRequest($latest['version'])) {
                $this->retryMessage = 'There is nothing newer to install.';
            }
        } catch (Throwable $e) {
            $this->retryMessage = $e->getMessage();
        }
    }

    /**
     * Which single status area frame to show, decided only from the updater's files:
     * starting, not_responding, step_1..step_6, done, rejected, failed, rolled_back,
     * error, check_failed, available, up_to_date, none.
     */
    #[Computed]
    public function frame(): string
    {
        $service = app(CeUpdateService::class);
        $now = now()->getTimestamp();

        $raw = $service->readStatus();
        $state = $raw['state'] ?? null;
        $statusAt = $service->parseTimestamp($raw['updated_at'] ?? null);
        $statusActive = in_array($state, CeUpdateService::ACTIVE_STATES, true);

        $requestAt = $service->pendingRequestModifiedAt();
        $waitingAt = $requestAt ?? $service->processingRequestModifiedAt();

        if ($statusActive && ! $service->isUpdateStalled() && ($waitingAt === null || ($statusAt !== null && $statusAt >= $waitingAt))) {
            return $this->stepFrame((string) $state, (string) ($raw['target_version'] ?? ''), $service);
        }

        $terminalOfThisRun = $requestAt === null
            && $waitingAt !== null
            && in_array($state, CeUpdateService::TERMINAL_STATES, true)
            && $statusAt !== null
            && $statusAt >= $waitingAt;

        if ($waitingAt !== null && ! $terminalOfThisRun) {
            return $now - $waitingAt >= CeUpdateService::NOT_RESPONDING_AFTER ? 'not_responding' : 'starting';
        }

        if ($this->errorMessage !== null) {
            return 'error';
        }

        if ($this->checkFailed) {
            return 'check_failed';
        }

        $status = $service->relevantStatus();
        $updateAvailable = $service->isUpdateAvailable();

        $terminal = match ($status['state'] ?? null) {
            'rejected', 'failed', 'rolled_back' => (string) $status['state'],
            'succeeded' => $updateAvailable ? null : 'done',
            default => null,
        };

        if ($terminal !== null) {
            return $terminal;
        }

        if ($updateAvailable && $service->cachedRelease() !== null) {
            return 'available';
        }

        if ($service->cachedRelease() !== null && $service->isValidReleaseVersion($service->currentVersion())) {
            return 'up_to_date';
        }

        return 'none';
    }

    /**
     * Whether the page should watch for the app going away (starting and every step).
     */
    #[Computed]
    public function isUpdating(): bool
    {
        return $this->frame === 'starting' || str_starts_with($this->frame, 'step_');
    }

    /**
     * Zero-based index of the highlighted step, null outside the step frames.
     */
    #[Computed]
    public function stepIndex(): ?int
    {
        return str_starts_with($this->frame, 'step_') ? ((int) substr($this->frame, 5)) - 1 : null;
    }

    /**
     * Unix time the running update was requested from this app, null when unknown (CLI run, old run).
     */
    #[Computed]
    public function runStartedAt(): ?int
    {
        if ($this->stepIndex === null) {
            return null;
        }

        $service = app(CeUpdateService::class);
        $status = $service->readStatus();
        $startedAt = $service->runStartedAt($status['target_version'] ?? null);
        $statusAt = $service->parseTimestamp($status['updated_at'] ?? null);

        return $startedAt !== null && $statusAt !== null && $startedAt <= $statusAt ? $startedAt : null;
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
    public function isActive(): bool
    {
        $service = app(CeUpdateService::class);

        return $service->isUpdateActive() && ! $service->isUpdateStalled();
    }

    #[Computed]
    public function isStalled(): bool
    {
        return app(CeUpdateService::class)->isUpdateStalled();
    }

    private function stepFrame(string $state, string $target, CeUpdateService $service): string
    {
        return match ($state) {
            'backing_up' => 'step_2',
            'pulling' => 'step_3',
            'migrating' => 'step_4',
            'healthcheck' => $service->isValidReleaseVersion($service->currentVersion()) && $service->currentVersion() === $target
                ? 'step_6'
                : 'step_5',
            default => 'step_1',
        };
    }

    /**
     * Keep how long a finished run took, then drop the sidecar so a later CLI run cannot reuse it.
     */
    private function settleRun(): void
    {
        $service = app(CeUpdateService::class);
        $status = $service->relevantStatus();

        if ($status === null || ! in_array($status['state'] ?? '', CeUpdateService::TERMINAL_STATES, true)) {
            return;
        }

        if ($service->hasProcessingRequest()) {
            return;
        }

        if (($status['state'] ?? '') === 'succeeded') {
            $startedAt = $service->runStartedAt($status['target_version'] ?? null);
            $finishedAt = $service->parseTimestamp($status['updated_at'] ?? null);

            if ($startedAt !== null && $finishedAt !== null && $finishedAt >= $startedAt) {
                $this->tookSeconds = $finishedAt - $startedAt;
            }
        }

        $service->forgetRun();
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
