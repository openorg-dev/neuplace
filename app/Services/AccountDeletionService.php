<?php

namespace App\Services;

use App\Mail\AccountDeletedConfirmation;
use App\Models\User;
use App\Models\UserSourceSetting;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * Order matters: revoke Google access before deleting the user because the
 * token row cascades with the user. Deletion still proceeds if Google is unreachable.
 *
 * Log out before calling this service; otherwise a remember-token refresh on
 * logout can recreate the deleted user row.
 */
class AccountDeletionService
{
    public function __construct(
        private AuthorizationService $authService,
        private OrphanSourceService $orphanSources,
    ) {}

    public function delete(User $user): void
    {
        $this->revokeGoogleAccess($user);

        $followedSourceIds = UserSourceSetting::withTrashed()
            ->where('user_id', $user->id)
            ->pluck('source_id')
            ->all();

        $user->delete();

        // Only send the confirmation email after deletion succeeds.
        if ($user->email) {
            Mail::to($user->email)->queue(
                new AccountDeletedConfirmation($user->name ?? 'User', $user->email)
            );
        }

        $this->orphanSources->prune($followedSourceIds);
    }

    private function revokeGoogleAccess(User $user): void
    {
        try {
            $this->authService->revokeToken($user->id);
        } catch (\Throwable $e) {
            Log::error("[AccountDeletion] Could not revoke Google access for User {$user->id}: {$e->getMessage()}");
        }
    }
}
