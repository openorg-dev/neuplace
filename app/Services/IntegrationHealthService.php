<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\IntegrationProblem;
use App\Enums\SourceOrigin;
use App\Models\GoogleToken;
use App\Models\Integration;
use App\Models\User;
use App\Models\UserSourceSetting;

/**
 * Decides whether a Google integration needs the user's attention. The phase
 * alone is not enough: it stays "done" when Google revokes or narrows the grant.
 */
class IntegrationHealthService
{
    public function problem(?Integration $integration, ?GoogleToken $token): ?IntegrationProblem
    {
        if (! $integration || $integration->phase === Integration::PHASE_REVOKED) {
            return null;
        }

        // Disconnecting Gmail pauses it; a paused YouTube still needs the grant to resume.
        if ($integration->provider === 'gmail' && $integration->phase === Integration::PHASE_PAUSED) {
            return null;
        }

        if ($token && (! $token->isValid() || $token->reconnect_required)) {
            return IntegrationProblem::ConnectionLost;
        }

        $scopes = config($integration->provider === 'youtube' ? 'google.youtube_scopes' : 'google.basic_scopes');

        if ($token?->lacksScopes($scopes)) {
            return IntegrationProblem::PermissionMissing;
        }

        return $integration->phase === Integration::PHASE_FAILED ? IntegrationProblem::Failed : null;
    }

    /**
     * Whether to point the user to their integrations: something is broken, or
     * YouTube was paused and may have been forgotten.
     */
    public function needsAttention(User $user): bool
    {
        $token = GoogleToken::where('user_id', $user->id)->first();

        return Integration::where('user_id', $user->id)
            ->whereIn('provider', ['gmail', 'youtube'])
            ->get()
            ->contains(fn (Integration $integration) => $integration->phase === Integration::PHASE_PAUSED
                ? $this->isPauseWorthRecalling($integration)
                : $this->problem($integration, $token) !== null);
    }

    /**
     * A disconnected Gmail, or a YouTube paused with its channels removed, was
     * given up on purpose; marking those would leave a mark nobody can clear.
     */
    private function isPauseWorthRecalling(Integration $integration): bool
    {
        return $integration->provider === 'youtube'
            && UserSourceSetting::where('user_id', $integration->user_id)
                ->whereHas('source', fn ($query) => $query->where('origin', SourceOrigin::YouTube))
                ->exists();
    }
}
