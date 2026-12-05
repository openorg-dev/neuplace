<?php

namespace App\Jobs;

use App\Events\Cache\UpdatesDeleted;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class PermanentDeleteTrashJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(public User $user) {}

    public function handle(): void
    {
        try {
            $settings = $this->user->retention_settings;
            $keepDays = $settings['trash_keep'] ?? 14;

            if ($keepDays > 0) {
                Log::info("Executioner: Hard delete started for User #{$this->user->id}");

                $deletedCount = $this->user->extractedEmails()
                    ->onlyTrashed()
                    ->where('deleted_at', '<', now()->subDays($keepDays))
                    ->forceDelete();

                if ($deletedCount > 0) {
                    UpdatesDeleted::dispatch($this->user->id);
                }

                Log::warning("Executioner Success: [{$deletedCount}] items purged for User #{$this->user->id}");
            }
        } catch (\Throwable $e) {
            Log::error("Executioner FAILED for User #{$this->user->id}: ".$e->getMessage(), [
                'user_id' => $this->user->id,
            ]);

            $this->fail($e);
        }
    }
}
