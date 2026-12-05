<?php

namespace App\Models;

use App\Exceptions\InvalidIntegrationTransitionException;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log;

class Integration extends Model
{
    use HasFactory;

    protected $table = 'integrations';

    const PHASE_PENDING = 'pending';

    const PHASE_CONNECTING = 'connecting';

    const PHASE_EXTRACTING = 'extracting';

    const PHASE_PROCESSING = 'processing';

    const PHASE_FINALIZING = 'finalizing';

    const PHASE_DONE = 'done';

    const PHASE_FAILED = 'failed';

    const PHASE_PAUSED = 'paused';

    const PHASE_REVOKED = 'revoked';

    protected $fillable = ['user_id', 'provider', 'message', 'phase', 'settings'];

    protected $casts = [
        'settings' => 'array',
    ];

    private const TRANSITIONS = [
        self::PHASE_PENDING => [self::PHASE_CONNECTING, self::PHASE_FAILED, self::PHASE_PAUSED, self::PHASE_REVOKED],
        self::PHASE_CONNECTING => [self::PHASE_EXTRACTING, self::PHASE_DONE, self::PHASE_FAILED, self::PHASE_PAUSED, self::PHASE_REVOKED],
        self::PHASE_EXTRACTING => [self::PHASE_PROCESSING, self::PHASE_FAILED, self::PHASE_PAUSED, self::PHASE_REVOKED],
        self::PHASE_PROCESSING => [self::PHASE_FINALIZING, self::PHASE_DONE, self::PHASE_FAILED, self::PHASE_PAUSED, self::PHASE_REVOKED],
        self::PHASE_FINALIZING => [self::PHASE_DONE, self::PHASE_FAILED],
        self::PHASE_DONE => [self::PHASE_PENDING, self::PHASE_PAUSED, self::PHASE_REVOKED],
        self::PHASE_FAILED => [self::PHASE_PENDING, self::PHASE_REVOKED],
        self::PHASE_PAUSED => [self::PHASE_PENDING, self::PHASE_REVOKED],
        self::PHASE_REVOKED => [self::PHASE_PENDING], // Allow reconnecting
    ];

    public function transitionTo(string $newPhase, ?string $message = null): static
    {
        $currentPhase = $this->phase;
        $allowed = self::TRANSITIONS[$currentPhase] ?? [];

        if (! in_array($newPhase, $allowed, true)) {
            $exception = new InvalidIntegrationTransitionException($currentPhase, $newPhase, $this->id);
            Log::error($exception->getMessage(), [
                'integration_id' => $this->id,
                'user_id' => $this->user_id,
                'provider' => $this->provider,
            ]);
            throw $exception;
        }

        $this->phase = $newPhase;
        $this->message = $message;
        $this->save();

        return $this;
    }

    /**
     * Set phase directly on a newly created record before transition validation applies.
     */
    public function initializePhase(string $phase, ?string $message = null): static
    {
        $this->phase = $phase;
        $this->message = $message;
        $this->save();

        return $this;
    }

    public static function revokeAllForUser(int $userId): void
    {
        // Revoke is a terminal state; transition validation is intentionally bypassed.
        static::where('user_id', $userId)
            ->whereNotIn('phase', [static::PHASE_REVOKED])
            ->update(['phase' => static::PHASE_REVOKED]);
    }
}
