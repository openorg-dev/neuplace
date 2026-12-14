<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\IntegrationProblem;
use App\Models\GoogleToken;
use App\Models\Integration;
use App\Models\User;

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
     * Whether something the user expects to be running is not. Paused
     * integrations are left out: they were stopped on purpose.
     */
    public function needsAttention(User $user): bool
    {
        $token = GoogleToken::where('user_id', $user->id)->first();

        return Integration::where('user_id', $user->id)
            ->whereIn('provider', ['gmail', 'youtube'])
            ->where('phase', '!=', Integration::PHASE_PAUSED)
            ->get()
            ->contains(fn (Integration $integration) => $this->problem($integration, $token) !== null);
    }
}
