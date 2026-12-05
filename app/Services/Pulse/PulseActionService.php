<?php

namespace App\Services\Pulse;

use App\Enums\PulseActionType;
use App\Models\PulseEvent;
use App\Models\User;
use App\Services\UserSourceSettingService;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class PulseActionService
{
    public function __construct(
        protected UserSourceSettingService $sourceSettingService
    ) {}

    /**
     * Handle a pulse action from the user.
     *
     * @param  string  $actionType  (PulseActionType)
     */
    public function handle(User $user, string $insightKey, string $actionType, array $payload = []): bool
    {
        $type = PulseActionType::tryFrom($actionType);

        if (! $type) {
            throw new InvalidArgumentException("Invalid action type: {$actionType}");
        }

        $result = DB::transaction(function () use ($user, $insightKey, $type, $payload) {
            $sourceId = $payload['source_id'] ?? null;
            if ($sourceId === '') {
                $sourceId = null;
            }

            // Handle Dismissals: Ensure a record exists in pulse_events to "remember" the dismissal
            if ($type === PulseActionType::DISMISS) {
                $now = now();

                // 🛡️ [v3.5 Final Optimization]
                // 1. Bulk update all historical records for this insight key
                $query = PulseEvent::where('user_id', $user->id)
                    ->where('insight_key', $insightKey);

                if ($sourceId) {
                    $query->where('source_id', $sourceId);
                } else {
                    $query->whereNull('source_id');
                }

                $query->update(['dismissed_at' => $now, 'status' => 'dismissed']);

                // 2. Ensure at least one record exists to serve as the "Dismissed" marker
                PulseEvent::firstOrCreate(
                    [
                        'user_id' => $user->id,
                        'insight_key' => $insightKey,
                        'source_id' => $sourceId,
                    ],
                    ['dismissed_at' => $now, 'shown_at' => $now, 'status' => 'dismissed']
                );

                return true;
            }

            // Handle Other Actions (Navigation, Mute, etc.)
            $event = PulseEvent::where('user_id', $user->id)
                ->where('insight_key', $insightKey)
                ->where('source_id', $sourceId)
                ->where('status', 'unread')
                ->latest('shown_at')
                ->first();

            $success = match ($type) {
                PulseActionType::OPEN_SOURCE => true, // Navigation handled via UI
                PulseActionType::OPEN_URL => true,    // Navigation handled via UI
                PulseActionType::INTENT => true,      // Navigation handled via UI
                PulseActionType::DISABLE_SOURCE => $this->handleMute($user, $payload),
                PulseActionType::FAVORITE_SOURCE => $this->handleFavorite($user, $payload),
                default => false,
            };

            if ($success && $event) {
                $event->update([
                    'acted_at' => now(),
                    'status' => 'read',
                    'action_type' => $type->value,
                ]);
            }

            return $success;
        });

        if ($result) {
            app(PulseEngine::class)->forget($user);
        }

        return $result;
    }

    protected function handleMute(User $user, array $payload): bool
    {
        $sourceId = $payload['source_id'] ?? null;
        if (! $sourceId) {
            return false;
        }

        $result = $this->sourceSettingService->toggleDisable($user->id, (int) $sourceId);

        return $result['success'] ?? false;
    }

    protected function handleFavorite(User $user, array $payload): bool
    {
        $sourceId = $payload['source_id'] ?? null;
        if (! $sourceId) {
            return false;
        }

        $result = $this->sourceSettingService->toggleFavorite($user->id, (int) $sourceId);

        return $result['success'] ?? false;
    }

    protected function handleDismiss(?PulseEvent $event): bool
    {
        return true; // Logging handled in transaction
    }
}
