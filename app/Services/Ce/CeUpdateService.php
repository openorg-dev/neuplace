<?php

namespace App\Services\Ce;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

class CeUpdateService
{
    public const VERSION_REGEX = '/^v[0-9]+\.[0-9]+\.[0-9]+$/';

    public const DIGEST_REGEX = '/^sha256:[a-f0-9]{64}$/';

    public const CACHE_KEY = 'ce.update.latest_release';

    public const REQUEST_FILE = 'request';

    public const STATUS_FILE = 'status.json';

    /** @var array<int, string> */
    public const ACTIVE_STATES = [
        'pending',
        'verifying',
        'backing_up',
        'pulling',
        'migrating',
        'healthcheck',
    ];

    /** @var array<int, string> */
    public const TERMINAL_STATES = [
        'succeeded',
        'rolled_back',
        'rejected',
        'failed',
    ];

    /**
     * Fetch the remote CE release manifest and persist valid payloads in cache.
     *
     * @return array{version: string, digest: string, notes_url: string, checked_at: string}|null
     */
    public function checkRemoteVersion(): ?array
    {
        $url = (string) config('neuplace.ce.version_url', 'https://neuplace.app/ce/latest.json');

        try {
            $response = Http::timeout(5)
                ->connectTimeout(3)
                ->acceptJson()
                ->get($url);
        } catch (Throwable $e) {
            Log::warning('CE version check request failed.', [
                'url' => $url,
                'error' => $e->getMessage(),
            ]);

            return null;
        }

        if (! $response->successful()) {
            Log::warning('CE version check returned non-success status.', [
                'url' => $url,
                'status' => $response->status(),
            ]);

            return null;
        }

        $payload = $response->json();

        if (! is_array($payload)) {
            Log::warning('CE version check returned non-JSON payload.', ['url' => $url]);

            return null;
        }

        $validated = $this->validateManifest($payload);

        if ($validated === null) {
            Log::warning('CE version check rejected invalid manifest schema.', ['url' => $url]);

            return null;
        }

        $validated['checked_at'] = now()->toIso8601ZuluString();

        Cache::put(self::CACHE_KEY, $validated, now()->addHours(48));

        return $validated;
    }

    /**
     * Read cached remote release metadata without issuing outbound HTTP calls.
     *
     * @return array{version: string, digest: string, notes_url: string, checked_at: string}|null
     */
    public function cachedRelease(): ?array
    {
        $cached = Cache::get(self::CACHE_KEY);

        if (! is_array($cached)) {
            return null;
        }

        $validated = $this->validateManifest($cached);

        if ($validated === null) {
            return null;
        }

        return [
            ...$validated,
            'checked_at' => is_string($cached['checked_at'] ?? null) ? $cached['checked_at'] : '',
        ];
    }

    public function currentVersion(): string
    {
        return (string) config('app.version', 'dev');
    }

    public function currentCommit(): string
    {
        return (string) config('app.commit', 'unknown');
    }

    public function isValidReleaseVersion(string $version): bool
    {
        return preg_match(self::VERSION_REGEX, $version) === 1;
    }

    public function isUpdateAvailable(): bool
    {
        $current = $this->currentVersion();

        if (! $this->isValidReleaseVersion($current)) {
            return false;
        }

        $latest = $this->cachedRelease();

        if ($latest === null) {
            return false;
        }

        return version_compare(ltrim($latest['version'], 'v'), ltrim($current, 'v'), '>');
    }

    public function hasPendingRequest(): bool
    {
        return $this->disk()->exists(self::REQUEST_FILE);
    }

    /**
     * Read raw updater status payload safely.
     *
     * @return array<string, mixed>|null
     */
    public function readStatus(): ?array
    {
        $disk = $this->disk();

        if (! $disk->exists(self::STATUS_FILE)) {
            return null;
        }

        try {
            $raw = $disk->get(self::STATUS_FILE);
        } catch (Throwable) {
            return null;
        }

        if (! is_string($raw) || trim($raw) === '') {
            return null;
        }

        $decoded = json_decode($raw, true);

        if (! is_array($decoded) || ! is_string($decoded['state'] ?? null)) {
            return null;
        }

        return $decoded;
    }

    /**
     * Return updater status relevant to the current or cached target version.
     *
     * @return array<string, mixed>|null
     */
    public function relevantStatus(): ?array
    {
        $status = $this->readStatus();

        if ($status === null) {
            return null;
        }

        $state = (string) $status['state'];

        if (in_array($state, self::ACTIVE_STATES, true)) {
            return $status;
        }

        if (! in_array($state, self::TERMINAL_STATES, true)) {
            return null;
        }

        if ($this->hasPendingRequest()) {
            return null;
        }

        $targetVersion = $status['target_version'] ?? null;
        $cachedVersion = $this->cachedRelease()['version'] ?? null;

        if (! is_string($targetVersion) || $targetVersion === '') {
            return null;
        }

        if ($targetVersion === $this->currentVersion() || ($cachedVersion !== null && $targetVersion === $cachedVersion)) {
            return $status;
        }

        return null;
    }

    public function isUpdateActive(): bool
    {
        if ($this->hasPendingRequest()) {
            return true;
        }

        $status = $this->readStatus();

        return $status !== null && in_array($status['state'] ?? '', self::ACTIVE_STATES, true);
    }

    /**
     * Atomically queue a version-only update request for the updater container.
     *
     * @throws AuthorizationException
     */
    public function requestUpdate(string $targetVersion): void
    {
        if (! Gate::allows('ce-admin')) {
            throw new AuthorizationException('Only CE administrators can trigger updates.');
        }

        if (! $this->isValidReleaseVersion($targetVersion)) {
            throw new InvalidArgumentException('Invalid CE release version format.');
        }

        $cached = $this->cachedRelease();

        if ($cached === null || $cached['version'] !== $targetVersion || ! $this->isUpdateAvailable()) {
            throw new InvalidArgumentException('Target version is not an available newer release.');
        }

        // Only reject when a request file is waiting or an active status is running;
        // stale terminal status from an earlier attempt never blocks a fresh request.
        if ($this->hasPendingRequest()) {
            throw new RuntimeException('An update request is already queued.');
        }

        $currentStatus = $this->readStatus();
        if ($currentStatus !== null && in_array($currentStatus['state'] ?? '', self::ACTIVE_STATES, true)) {
            throw new RuntimeException('An update is already in progress.');
        }

        $disk = $this->disk();
        $tempFile = '.request.tmp.'.bin2hex(random_bytes(8));

        try {
            if (! $disk->put($tempFile, "{$targetVersion}\n")) {
                throw new RuntimeException('Failed to write temporary update request file.');
            }

            if (! $disk->move($tempFile, self::REQUEST_FILE)) {
                throw new RuntimeException('Failed to finalize update request file.');
            }
        } catch (Throwable $e) {
            if ($disk->exists($tempFile)) {
                $disk->delete($tempFile);
            }

            throw $e;
        }
    }

    /**
     * @param  array<string, mixed>|null  $release
     */
    public function resolveSafeNotesUrl(?array $release): ?string
    {
        $url = $release['notes_url'] ?? null;

        if (! is_string($url) || $url === '') {
            return null;
        }

        if (! str_starts_with($url, 'https://') || filter_var($url, FILTER_VALIDATE_URL) === false) {
            return null;
        }

        return $url;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{version: string, digest: string, notes_url: string}|null
     */
    private function validateManifest(array $payload): ?array
    {
        $version = $payload['version'] ?? null;
        $digest = $payload['digest'] ?? null;
        $notesUrl = $payload['notes_url'] ?? null;

        if (! is_string($version) || ! $this->isValidReleaseVersion($version)) {
            return null;
        }

        if (! is_string($digest) || preg_match(self::DIGEST_REGEX, $digest) !== 1) {
            return null;
        }

        if (! is_string($notesUrl) || ! str_starts_with($notesUrl, 'https://') || filter_var($notesUrl, FILTER_VALIDATE_URL) === false) {
            return null;
        }

        return [
            'version' => $version,
            'digest' => $digest,
            'notes_url' => $notesUrl,
        ];
    }

    private function disk(): \Illuminate\Contracts\Filesystem\Filesystem
    {
        return Storage::disk((string) config('neuplace.ce.updater_disk', 'updater_requests'));
    }
}
