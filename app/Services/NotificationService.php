<?php

namespace App\Services;

use App\Models\UserNotification;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class NotificationService
{
    /**
     * @var array<int|string, callable(\App\Models\User|null, self): array<int, array<string, mixed>>>
     */
    private static array $alertProviders = [];

    /**
     * Register an external dynamic alert provider (e.g. from optional modules).
     *
     * @param  callable(\App\Models\User|null, self): array<int, array<string, mixed>>  $provider
     */
    public static function registerAlertProvider(callable $provider, ?string $key = null): void
    {
        if ($key !== null) {
            self::$alertProviders[$key] = $provider;

            return;
        }

        self::$alertProviders[] = $provider;
    }

    /**
     * Notify a user using the new domain-based architecture.
     *
     * @param  int  $userId  Target User ID
     * @param  string  $type  domain.event format (e.g., sync.completed)
     * @param  string|null  $message  Optional static message (Backend should prefer raw data)
     * @param  array  $meta  Optional metadata for dynamic UI messages
     * @param  string|null  $dedupKey  Unique key to prevent double notification
     */
    public function notify(
        int $userId,
        string $type,
        ?string $message = null,
        array $meta = [],
        ?string $dedupKey = null,
        ?string $actionText = null,
        ?string $actionUrl = null,
        ?array $actionParams = null,
        ?bool $isDismissible = null,
        ?int $lifetimeHours = null,
        string $displayMode = 'alert'
    ): ?UserNotification {
        // 1. User Preference Check (Opt-out)
        // Avoid N+1 by checking if we already have the user model or just doing a lean query
        $user = \App\Models\User::select('id', 'preferences')->find($userId);
        if ($user && ! $user->wantsNotification($type)) {
            return null; // User opted out of this specific notification type
        }

        // 2. Logic Resolution (Dismissibility & Rules)
        $isDismissible = $this->resolveIsDismissible($type, $isDismissible);

        // 3. Lifespan Calculation
        $expiresAt = null;
        if ($lifetimeHours === null) {
            $configCategories = Config::get('notifications.categories', []);
            foreach ($configCategories as $cat) {
                if (isset($cat['type_prefix']) && Str::startsWith($type, $cat['type_prefix'])) {
                    $lifetimeHours = $cat['lifetime'] ?? null;
                    break;
                }
            }
        }

        if ($lifetimeHours) {
            $expiresAt = now()->addHours($lifetimeHours);
        }

        // 3. Idempotent Upsert (updateOrCreate)
        // We use updateOrCreate on [user_id, dedup_key] to ensure only one row exists.
        // If a record exists (even if read), we update it and reset read_at to null.
        $attributes = [
            'user_id' => $userId,
            'dedup_key' => $dedupKey,
        ];

        $values = [
            'type' => $type,
            'message' => $message ?? null,
            'meta' => $meta,
            'action_text' => $actionText,
            'action_url' => $actionUrl,
            'action_params' => $actionParams,
            'is_dismissible' => $isDismissible,
            'display_mode' => $displayMode,
            'expires_at' => $expiresAt,
            'read_at' => null, // Always reset to unread on notify
        ];

        try {
            // If no dedupKey, we just create a new one every time
            if (! $dedupKey) {
                $notification = UserNotification::create(array_merge($attributes, $values));
            } else {
                $notification = UserNotification::updateOrCreate($attributes, $values);
            }

            // 4. Dispatch Events (Broadcast for background jobs and non-Livewire contexts to others)
            broadcast(new \App\Events\NotificationCreated($notification))->toOthers();

            return $notification;
        } catch (\Exception $e) {
            Log::error('Failed to create/update notification: '.$e->getMessage(), [
                'user_id' => $userId,
                'type' => $type,
                'dedup_key' => $dedupKey,
            ]);

            return null;
        }
    }

    /**
     * Get dynamic platform alerts (Standardized)
     */
    public function getDynamicPlatformAlerts(): array
    {
        $alerts = [];
        $user = auth()->user();

        // if ($user && !$user->hasVerifiedEmail()) {
        //     $alerts[] = [
        //         'id'             => 'email_verification_pending',
        //         'display_mode'   => 'alert',
        //         'message'        => 'Please verify your email address. Didn\'t receive the email?',
        //         'action_text'    => 'Resend verification',
        //         'action_url'     => 'livewire:resendVerification',
        //         'is_dismissible' => false,
        //         'ui_config'      => [
        //             'style' => 'warning',
        //             'icon'  => 'info-fill',
        //         ],
        //     ];
        // }

        // Onboarding Status dynamic alert removed. We now rely on the unified 'auth.welcome' DB notification.

        // 2. Google Connection Expired (Integration Domain)
        if (
            ! \App\Services\OnboardingStatusService::isNewUser() &&
            \App\Services\OnboardingStatusService::isGoogleTokenInvalid()
        ) {
            $token = auth()->user()->googleToken;
            $isPermissionIssue = $token && $token->last_error === 'insufficient_permissions';

            $type = 'integration.action_required';
            $message = $isPermissionIssue
              ? 'Your Google account requires additional permissions.'
              : 'Your Google account connection has expired.';

            // Title alone suffices for expired connections; permissions explain the reason.
            $description = $isPermissionIssue
              ? '{action} to sync "mark as read" with Gmail.'
              : null;

            $alerts[] = [
                'id' => 'integration_action_required',
                'type' => $type,
                'message' => $message,
                'meta' => $description ? ['description' => $description] : [],
                'action_text' => 'Reconnect Google',
                'action_url' => 'google.connect',
                'resolved_action_url' => route('google.connect'),
                'is_dismissible' => $this->resolveIsDismissible($type),
                'ui_config' => $this->resolveUiConfig($type),
                'display_mode' => 'alert',
            ];
        }

        // 2.5 Pending Integrations
        if ($user) {
            $pendingIntegrations = \App\Models\Integration::where('user_id', $user->id)
                ->whereIn('phase', [\App\Models\Integration::PHASE_PENDING, \App\Models\Integration::PHASE_CONNECTING])
                ->get();

            foreach ($pendingIntegrations as $pendingIntegration) {
                $type = 'integration.action_required';
                $providerName = ucfirst($pendingIntegration->provider);

                $alerts[] = [
                    'id' => 'integration_pending_'.$pendingIntegration->provider,
                    'type' => $type,
                    'message' => "Your {$providerName} integration setup is incomplete.",
                    'meta' => ['description' => 'We cannot sync your data until setup is finished. Please {action}.'],
                    'action_text' => 'finish setup',
                    'action_url' => 'link',
                    'resolved_action_url' => route('integrations.'.$pendingIntegration->provider),
                    'is_dismissible' => $this->resolveIsDismissible($type),
                    'ui_config' => $this->resolveUiConfig($type),
                    'display_mode' => 'alert',
                ];
            }
        }

        if ($user && app(SyncOnStartService::class)->isActive($user->id)) {
            $alerts[] = [
                'id' => 'sync_on_start_active',
                'type' => 'integration.sync.active',
                'message' => 'Syncing your updates...',
                'meta' => [],
                'is_dismissible' => false,
                'display_mode' => 'notice',
                'ui_config' => [
                    'style' => 'info',
                    'icon' => 'arrows-clockwise',
                ],
            ];
        }

        foreach (self::$alertProviders as $provider) {
            foreach ($provider($user, $this) as $alert) {
                $alerts[] = $alert;
            }
        }

        return $alerts;
    }

    /**
     * 🛰️ Pulse Intelligence Bridge: Convert Signal Engine insights into notices.
     */
    public function getDynamicPulseInsights(int $userId): array
    {
        $ttl = config('pulse.debug') ? now()->addSeconds(30) : now()->addMinutes(10);

        return Cache::remember("user.{$userId}.pulse_notices_v1", $ttl, function () use ($userId) {
            $notices = [];
            $user = \App\Models\User::find($userId);
            if (! $user) {
                return [];
            }

            // 1. Real Engine Execution (Optional/Background)
            try {
                $builder = app(\App\Services\Pulse\PulseDatasetBuilder::class);
                $engine = app(\App\Services\Pulse\PulseEngine::class);
                $dataset = $builder->build($user);

                $currentInsights = $engine->run($user, $dataset);

                $entries = $this->computePulseCandidates($user, collect($currentInsights), true);
                $this->commitPulseList(
                    $user,
                    array_column(array_column($entries, 'notice'), 'id'),
                    array_column(array_filter($entries, fn (array $entry) => $entry['fresh']), 'notice'),
                );
                $notices = array_column($entries, 'notice');
            } catch (\Exception $e) {
                Log::error('Pulse Engine execution skipped in NotificationService: '.$e->getMessage());
            }

            return $notices ?? [];
        });
    }

    /**
     * Legacy one-shot path: compute the candidates and commit them as the shown list.
     */
    public function getDynamicPulseInsightsViaRecon(int $userId): array
    {
        $user = \App\Models\User::find($userId);
        $entries = $this->getPulseCandidates($userId);
        if (! $user) {
            return [];
        }

        $this->commitPulseList(
            $user,
            array_column(array_column($entries, 'notice'), 'id'),
            array_column(array_filter($entries, fn (array $entry) => $entry['fresh']), 'notice'),
        );

        return array_column($entries, 'notice');
    }

    /**
     * Ranked Pulse candidates for a user. Has no side effects: it neither records
     * events nor expires any.
     *
     * Each entry carries the notice and whether it comes from a fresh engine
     * insight (`fresh`) or was recovered from a stored, still-active event.
     *
     * @return array<int, array{notice: array<string, mixed>, fresh: bool}>
     */
    public function getPulseCandidates(int $userId, bool $includeRead = true): array
    {
        $user = \App\Models\User::find($userId);
        if (! $user || $user->isLearningSources()) {
            return [];
        }

        $context = new \App\Recon\DTO\ReconContext(user: $user);
        $result = app(\App\Recon\ReconEngine::class)->runModule('pulse', $user, $context);

        if (! $result) {
            return [];
        }

        return $this->computePulseCandidates($user, collect($result->signals), $includeRead);
    }

    /**
     * Record the list that is shown and expire the active events that are not on it.
     *
     * @param  array<int, string>  $visibleNoticeIds  Notice ids of every card on the list
     * @param  array<int, array<string, mixed>>  $newNotices  Notices that enter the list now and need an event row
     */
    public function commitPulseList(\App\Models\User $user, array $visibleNoticeIds, array $newNotices): void
    {
        $eventsRepo = app(\App\Services\Pulse\PulseEventRepository::class);

        foreach ($newNotices as $notice) {
            $sourceId = $notice['meta']['source_id'] ?? null;
            $eventsRepo->record($user, $notice['meta']['pulse_key'], $sourceId !== null ? (int) $sourceId : null, $notice);
        }

        $lifetimeHours = config('pulse.lifetimes.default', 48);
        $graceHours = config('pulse.lifetimes.read_grace_period_hours', 12);

        $expiredIds = \App\Models\PulseEvent::where('user_id', $user->id)
            ->whereIn('status', ['unread', 'read'])
            // Only events the active query could still show; older rows are already out of view.
            ->where(function ($q) use ($lifetimeHours, $graceHours) {
                $q->where('shown_at', '>=', now()->subHours($lifetimeHours))
                    ->orWhere('acted_at', '>=', now()->subHours($graceHours));
            })
            ->get(['id', 'insight_key', 'source_id'])
            ->reject(function (\App\Models\PulseEvent $event) use ($visibleNoticeIds) {
                $sourceIdStr = $event->source_id !== null ? (string) $event->source_id : '';
                $noticeId = 'p:'.$event->insight_key.($sourceIdStr !== '' ? ':'.$sourceIdStr : '');

                return in_array($noticeId, $visibleNoticeIds, true);
            })
            ->pluck('id')
            ->all();

        if ($expiredIds !== []) {
            \App\Models\PulseEvent::whereIn('id', $expiredIds)
                ->update(['status' => 'expired']);
        }
    }

    /**
     * @return array<int, array{notice: array<string, mixed>, fresh: bool}>
     */
    private function computePulseCandidates(\App\Models\User $user, \Illuminate\Support\Collection $currentInsights, bool $includeRead): array
    {
        $entries = [];
        $userId = $user->id;

        // A. Load Active Pulse Events from DB (Persistent Tasks within Lifetime)
        $lifetimeHours = config('pulse.lifetimes.default', 48);
        $graceHours = config('pulse.lifetimes.read_grace_period_hours', 12);
        $maxReadItems = config('pulse.lifetimes.max_read_items', 5);

        $activeEvents = \App\Models\PulseEvent::where('user_id', $userId)
            ->where('status', '!=', 'dismissed')
            ->where(function ($q) use ($lifetimeHours, $graceHours) {
                $q->where(function ($sub) use ($lifetimeHours) {
                    $sub->where('status', 'unread')
                        ->where('shown_at', '>=', now()->subHours($lifetimeHours));
                })
                    ->orWhere(function ($sub) use ($graceHours) {
                        $sub->where('status', 'read')
                            ->where('acted_at', '>=', now()->subHours($graceHours));
                    });
            })
            ->orderByDesc('acted_at')
            ->get();

        $unreadEvents = $activeEvents->where('status', 'unread');
        $readEvents = $includeRead ? $activeEvents->where('status', 'read')->take($maxReadItems) : collect();

        $activeEvents = $unreadEvents->merge($readEvents)
            ->sortByDesc('shown_at')
            ->values();

        // C. Format Current Insights
        $processedKeys = [];
        $processedSourceIds = [];

        foreach ($currentInsights as $insight) {
            $formatted = app(\App\Services\Pulse\Presenters\IntelligencePresenter::class)->format($insight);
            $notice = $this->mapInsightToNotice($formatted);

            $entries[] = ['notice' => $notice, 'fresh' => true];
            $processedKeys[] = $notice['id'];
            if ($insight->sourceId) {
                $processedSourceIds[] = (int) $insight->sourceId;
            }
        }

        // D. Recovery: Add Orphans
        foreach ($activeEvents as $event) {
            $sourceIdStr = $event->source_id !== null ? (string) $event->source_id : '';
            $noticeId = 'p:'.$event->insight_key.($sourceIdStr !== '' ? ':'.$sourceIdStr : '');

            if (in_array($noticeId, $processedKeys)) {
                continue;
            }
            if ($event->source_id && in_array((int) $event->source_id, $processedSourceIds)) {
                continue;
            }

            if ($event->payload) {
                $payload = $event->payload;
                if ($event->status === 'read') {
                    $payload['is_read'] = true;
                }
                $entries[] = ['notice' => $payload, 'fresh' => false];

                if ($event->source_id) {
                    $processedSourceIds[] = (int) $event->source_id;
                }
            }
        }

        return array_slice($entries, 0, config('pulse.limits.max_visible', 4));
    }

    /**
     * Internal mapper: Pulse Insight -> Notification Notice format.
     */
    protected function mapInsightToNotice(array $insight): array
    {
        $key = $insight['key'];
        $style = 'intelligence'; // 🌿 Enforced brand style for Pulse Intelligence

        // Pick the first primary action or fallback to 'Analyze'
        $primaryAction = ($insight['actions'] ?? [])[0] ?? null;

        // [v3.8 FIX] Hardened ID stringification to match recovery logic
        $sourceId = $insight['sourceId'] ?? null;
        $sourceIdStr = $sourceId !== null ? (string) $sourceId : '';

        $uiActions = $insight['actions'] ?? [];
        if (isset($uiActions[0])) {
            $uiActions[0]['label'] = 'Review';
        }

        return [
            'id' => 'p:'.$key.($sourceIdStr !== '' ? ':'.$sourceIdStr : ''),
            'type' => 'pulse.insight',
            'message' => $insight['full_sentence'] ?? $insight['title'],
            'meta' => [
                'description' => $insight['rationale'] ?? '',
                'pulse_key' => $key,
                'source_id' => $insight['sourceId'] ?? null,
            ],
            'is_dismissible' => true,
            'display_mode' => 'notice',
            'ui_config' => [
                'style' => $style,
                'icon' => $insight['icon'] ?? 'sparkle-fill',
            ],
            'action_text' => 'Review',
            'action_url' => 'pulse.analyze', // Intent is preserved
            'action_params' => ['key' => $key],
            'ui_actions' => $uiActions,
        ];
    }

    /**
     * Helper: Resolve UI config (style/icon) from central mapping.
     */
    public function resolveUiConfig(string $type): array
    {
        $mappings = Config::get('notifications.ui_mapping', []);

        // 1. Exact match (e.g., 'source.favorite.completed')
        if (isset($mappings[$type])) {
            return $mappings[$type];
        }

        // Split type into segments for wildcard checks
        $segments = explode('.', $type);
        $domain = $segments[0] ?? null;
        $state = end($segments);

        // 2. State wildcard (e.g., '*.completed')
        if ($state && isset($mappings['*.'.$state])) {
            return $mappings['*.'.$state];
        }

        // 3. Domain wildcard (e.g., 'source.*')
        if ($domain && isset($mappings[$domain.'.*'])) {
            return $mappings[$domain.'.*'];
        }

        // 4. Default fallback
        return $mappings['default'] ?? [
            'style' => 'info',
            'icon' => 'info-fill',
        ];
    }

    /**
     * Helper: Standardized dismissibility rules by domain/type.
     */
    public function resolveIsDismissible(string $type, ?bool $explicit = null): bool
    {
        // If explicitly provided, respect it.
        if ($explicit !== null) {
            return $explicit;
        }

        $domain = explode('.', $type)[0] ?? '';

        // RULE: Integrations are never dismissible
        if ($domain === 'integration') {
            return false;
        }

        // RULE: Initialization action required is never dismissible
        if ($type === 'initialization.action_required') {
            return false;
        }

        return true;
    }

    /**
     * Mark notifications as seen
     */
    public function markAsSeen(int|array $notificationIds, int $userId): void
    {
        UserNotification::whereIn('id', (array) $notificationIds)
            ->where('user_id', $userId)
            ->whereNull('seen_at')
            ->update(['seen_at' => now()]);
    }

    /**
     * Get active notifications for a user
     */
    public function getActiveNotifications(int $userId): Collection
    {
        return \App\Models\UserNotification::where('user_id', $userId)
            ->whereIn('display_mode', ['alert', 'notice'])
            ->active()
            ->orderByDesc('updated_at')
            ->get();
    }

    /**
     * Mark a notification as read
     */
    public function markAsRead(int $notificationId, int $userId): bool
    {
        $notification = UserNotification::where('id', $notificationId)
            ->where('user_id', $userId)
            ->first();

        if ($notification) {
            return $notification->markAsRead();
        }

        return false;
    }

    /**
     * Mark every unread notification of a type as read, e.g. a prompt whose
     * action the user has just completed elsewhere.
     */
    public function markTypeAsRead(int $userId, string $type): int
    {
        return UserNotification::where('user_id', $userId)
            ->where('type', $type)
            ->whereNull('read_at')
            ->update(['read_at' => now()]);
    }

    public function markAllAsRead(int $userId): int
    {
        return UserNotification::where('user_id', $userId)
            ->whereNull('read_at')
            ->update(['read_at' => now()]);
    }
}
