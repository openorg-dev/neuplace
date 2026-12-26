<?php

namespace App\Services\Ce;

use Carbon\Carbon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Filesystem\Filesystem;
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

    /** File the updater renames the request to while it works on it. */
    public const PROCESSING_FILE = '.request.processing';

    /** Sidecar written by the app: which target was requested and when. */
    public const RUN_FILE = '.run.json';

    /** Seconds after which an unpicked request is reported as "updater not responding". */
    public const NOT_RESPONDING_AFTER = 30;

    /** Seconds a terminal status without a target version stays visible. */
    public const EMPTY_TARGET_TERMINAL_WINDOW = 600;

    /** Seconds an active status may stay unchanged, with a processing file left, before the updater counts as dead. */
    public const STALLED_AFTER = 1800;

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

    public function hasProcessingRequest(): bool
    {
        return $this->disk()->exists(self::PROCESSING_FILE);
    }

    /**
     * Unix time the waiting request file was written, null when none waits.
     */
    public function pendingRequestModifiedAt(): ?int
    {
        return $this->modifiedAt(self::REQUEST_FILE);
    }

    /**
     * Unix time of the file the updater is (or was) working on, null when none exists.
     */
    public function processingRequestModifiedAt(): ?int
    {
        return $this->modifiedAt(self::PROCESSING_FILE);
    }

    /**
     * Seconds the request has been waiting, null when no request file exists.
     */
    public function pendingRequestAge(): ?int
    {
        $modifiedAt = $this->pendingRequestModifiedAt();

        return $modifiedAt === null ? null : max(0, now()->getTimestamp() - $modifiedAt);
    }

    /**
     * Unix time the current run was requested by the app, only when the sidecar belongs to $target.
     */
    public function runStartedAt(?string $target): ?int
    {
        if ($target === null || $target === '') {
            return null;
        }

        $disk = $this->disk();

        try {
            $raw = $disk->exists(self::RUN_FILE) ? $disk->get(self::RUN_FILE) : null;
        } catch (Throwable) {
            return null;
        }

        $decoded = is_string($raw) ? json_decode($raw, true) : null;

        if (! is_array($decoded) || ($decoded['target'] ?? null) !== $target) {
            return null;
        }

        return $this->parseTimestamp($decoded['requested_at'] ?? null);
    }

    public function forgetRun(): void
    {
        $disk = $this->disk();

        if ($disk->exists(self::RUN_FILE)) {
            $disk->delete(self::RUN_FILE);
        }
    }

    public function parseTimestamp(mixed $value): ?int
    {
        if (! is_string($value) || $value === '') {
            return null;
        }

        try {
            return Carbon::parse($value)->getTimestamp();
        } catch (Throwable) {
            return null;
        }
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
            $updatedAt = $this->parseTimestamp($status['updated_at'] ?? null);

            return $updatedAt !== null && now()->getTimestamp() - $updatedAt <= self::EMPTY_TARGET_TERMINAL_WINDOW
                ? $status
                : null;
        }

        if ($targetVersion === $this->currentVersion() || ($cachedVersion !== null && $targetVersion === $cachedVersion)) {
            return $status;
        }

        return null;
    }

    /**
     * The updater was killed mid-run: its processing file is still there and the
     * active status has not changed for STALLED_AFTER seconds.
     */
    public function isUpdateStalled(): bool
    {
        if (! $this->hasProcessingRequest()) {
            return false;
        }

        $status = $this->readStatus();

        if ($status === null || ! in_array($status['state'] ?? '', self::ACTIVE_STATES, true)) {
            return false;
        }

        $updatedAt = $this->parseTimestamp($status['updated_at'] ?? null);

        return $updatedAt !== null && now()->getTimestamp() - $updatedAt >= self::STALLED_AFTER;
    }

    public function isUpdateActive(): bool
    {
        if ($this->hasPendingRequest() || $this->hasProcessingRequest()) {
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

        if ($this->hasProcessingRequest()) {
            throw new RuntimeException('The updater has not finished its previous run. Restart it on the server, then try again.');
        }

        $currentStatus = $this->readStatus();
        if ($currentStatus !== null && in_array($currentStatus['state'] ?? '', self::ACTIVE_STATES, true)) {
            throw new RuntimeException('An update is already in progress.');
        }

        $this->writeRequest($targetVersion);
    }

    /**
     * Replace a request the updater has not picked up ("Try again").
     *
     * The target is never taken from the caller's input beyond what the cached
     * release says: it must equal the cached release and still be newer than the
     * running version. When it no longer is (for example a CLI update ran meanwhile),
     * the stale request is removed and nothing is queued.
     *
     * @return bool true when a new request was queued
     *
     * @throws AuthorizationException
     */
    public function replaceRequest(string $targetVersion): bool
    {
        if (! Gate::allows('ce-admin')) {
            throw new AuthorizationException('Only CE administrators can trigger updates.');
        }

        if (! $this->isValidReleaseVersion($targetVersion)) {
            throw new InvalidArgumentException('Invalid CE release version format.');
        }

        if ($this->hasProcessingRequest()) {
            throw new RuntimeException('The updater has not finished its previous run. Restart it on the server, then try again.');
        }

        $currentStatus = $this->readStatus();
        if ($currentStatus !== null && in_array($currentStatus['state'] ?? '', self::ACTIVE_STATES, true)) {
            throw new RuntimeException('An update is already in progress.');
        }

        $cached = $this->cachedRelease();

        if ($cached === null || $cached['version'] !== $targetVersion || ! $this->isUpdateAvailable()) {
            $this->discardRequest();

            return false;
        }

        $this->discardRequest();
        $this->writeRequest($targetVersion);

        return true;
    }

    private function discardRequest(): void
    {
        $disk = $this->disk();

        if ($disk->exists(self::REQUEST_FILE)) {
            $disk->delete(self::REQUEST_FILE);
        }

        $this->forgetRun();
    }

    /**
     * Write the run sidecar, then the request, each as temp file plus move.
     */
    private function writeRequest(string $targetVersion): void
    {
        $this->writeAtomically(self::RUN_FILE, (string) json_encode([
            'target' => $targetVersion,
            'requested_at' => now()->utc()->toIso8601ZuluString(),
        ]));

        try {
            $this->writeAtomically(self::REQUEST_FILE, "{$targetVersion}\n");
        } catch (Throwable $e) {
            $this->forgetRun();

            throw $e;
        }
    }

    private function writeAtomically(string $file, string $contents): void
    {
        $disk = $this->disk();
        $tempFile = '.request.tmp.'.bin2hex(random_bytes(8));

        try {
            if (! $disk->put($tempFile, $contents)) {
                throw new RuntimeException('Failed to write temporary update request file.');
            }

            if ($file === self::RUN_FILE && $disk->exists($file)) {
                $disk->delete($file);
            }

            if (! $disk->move($tempFile, $file)) {
                throw new RuntimeException('Failed to finalize update request file.');
            }
        } catch (Throwable $e) {
            if ($disk->exists($tempFile)) {
                $disk->delete($tempFile);
            }

            throw $e;
        }
    }

    private function modifiedAt(string $file): ?int
    {
        $disk = $this->disk();

        try {
            return $disk->exists($file) ? $disk->lastModified($file) : null;
        } catch (Throwable) {
            return null;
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

    private function disk(): Filesystem
    {
        return Storage::disk((string) config('neuplace.ce.updater_disk', 'updater_requests'));
    }
}
