<?php

declare(strict_types=1);

namespace App\Services\Tagging;

use App\Enums\AiConnectionStatus;
use App\Jobs\QueueSourceRedescriptionJob;
use App\Models\Source;
use App\Models\User;
use App\Services\Ai\AiConnectionHealth;
use App\Services\Ai\AiSettings;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Coordinates admin-triggered redescription of already-described sources.
 */
final class SourceRedescription
{
    public const BATCH_NAME = 'describe-sources-again';

    public const STALE_AFTER_HOURS = 6;

    public function __construct(
        private readonly AiConnectionHealth $health,
        private readonly AiSettings $aiSettings,
    ) {}

    /**
     * @return Builder<Source>
     */
    public function query(User $user): Builder
    {
        return Source::query()
            ->forUser($user->id)
            ->where('status_tagging', Source::STATUS_SUCCESS);
    }

    public function describedCount(User $user): int
    {
        return $this->query($user)->count();
    }

    public function canStart(User $user): bool
    {
        if (! Gate::forUser($user)->allows('ce-admin')) {
            return false;
        }

        if ($this->health->status() !== AiConnectionStatus::Healthy) {
            return false;
        }

        if (! $user->acceptsAiProvider($this->aiSettings->activeProvider())) {
            return false;
        }

        if ($this->activeBatchRow() !== null) {
            return false;
        }

        return $this->describedCount($user) > 0;
    }

    public function start(User $user): bool
    {
        $lock = Cache::lock('source-redescription-start', 10);

        if (! $lock->get()) {
            return false;
        }

        try {
            if (! $this->canStart($user)) {
                return false;
            }

            $count = $this->describedCount($user);

            Bus::batch([new QueueSourceRedescriptionJob($user->id)])
                ->name(self::BATCH_NAME)
                ->allowFailures()
                ->onQueue('low')
                ->withOption('described_count', $count)
                ->dispatch();

            return true;
        } finally {
            $lock->release();
        }
    }

    /**
     * @return array{total: int, left: int}|null
     */
    public function progress(): ?array
    {
        $row = $this->activeBatchRow();

        if ($row === null) {
            return null;
        }

        $totalJobs = (int) $row->total_jobs;
        $pendingJobs = (int) $row->pending_jobs;
        $failedJobs = (int) $row->failed_jobs;

        // While only the loader job is in the batch, report the initial described count.
        if ($totalJobs <= 1) {
            $options = is_string($row->options) && $row->options !== ''
                ? @unserialize($row->options, ['allowed_classes' => false])
                : [];
            $describedCount = is_array($options) && isset($options['described_count'])
                ? (int) $options['described_count']
                : max(0, $pendingJobs - $failedJobs);

            return [
                'total' => $describedCount,
                'left' => $describedCount,
            ];
        }

        $total = $totalJobs - 1;

        // The loader itself is still pending while it adds jobs.
        return [
            'total' => $total,
            'left' => min($total, $pendingJobs - $failedJobs),
        ];
    }

    private function activeBatchRow(): ?object
    {
        return DB::table('job_batches')
            ->where('name', self::BATCH_NAME)
            ->whereNull('cancelled_at')
            ->whereColumn('pending_jobs', '>', 'failed_jobs')
            ->where('created_at', '>', now()->subHours(self::STALE_AFTER_HOURS)->getTimestamp())
            ->orderByDesc('created_at')
            ->first();
    }
}
