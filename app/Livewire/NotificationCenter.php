<?php

namespace App\Livewire;

use App\Services\NotificationService;
use App\Services\SyncOnStartService;
use App\Traits\DispatchableNotifications;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Livewire\Component;

class NotificationCenter extends Component
{
    use DispatchableNotifications;

    public array $alerts = [];

    public array $notices = [];

    public function getListeners()
    {
        $userId = auth()->id();

        return [
            "echo-private:user.{$userId},.NotificationCreated" => 'loadNotifications',
            'notification-created' => 'loadNotifications',
            'updates.sync.completed' => 'onSyncCompleted',
        ];
    }

    public function onSyncCompleted(?int $userId = null, array $stats = [], array $affectedSourceIds = []): void
    {
        if ($userId !== null && $userId !== auth()->id()) {
            return;
        }

        $this->loadNotifications();
    }

    public function loadNotifications($payload = null): void
    {
        $service = new NotificationService;

        // 1. Fetch database notifications
        $dbNotificationsModels = $service->getActiveNotifications(auth()->id());

        // 2. Mark as seen ONLY if there are unseen notifications (Optimization)
        $unseenIds = $dbNotificationsModels->whereNull('seen_at')->pluck('id')->toArray();
        if (! empty($unseenIds)) {
            $service->markAsSeen($unseenIds, auth()->id());
        }

        $dbNotifications = $dbNotificationsModels
            ->each(fn ($n) => $n->append(['resolved_action_url', 'ui_config']))
            ->toArray();

        // Fetch dynamic platform alerts (Standardized with ui_config)
        $systemAlerts = $service->getDynamicPlatformAlerts();

        // An expired Google connection already explains a failed Gmail sync and
        // carries the reconnect action, so the sync failure alert would only repeat it.
        if (collect($systemAlerts)->contains('id', 'integration_action_required')) {
            $dbNotifications = array_values(array_filter(
                $dbNotifications,
                fn ($n) => $n['type'] !== 'integration.gmail.sync.failed'
            ));
        }

        // Merge: DB notifications (like welcome) first, then System alerts
        $merged = array_merge($dbNotifications, $systemAlerts);

        // Pre-process actions for the UI
        $processed = array_map(function ($n) {
            $style = $n['ui_config']['style'] ?? 'info';
            $icon = $n['ui_config']['icon'] ?? 'info-fill';
            if ($icon === 'bolt') {
                $icon = 'lightning';
            }
            $displayMode = $n['display_mode'] ?? 'alert';

            $actionUrl = $n['action_url'] ?? '';
            $isLivewire = Str::startsWith($actionUrl, 'livewire:');
            $livewireAction = $isLivewire ? Str::after($actionUrl, 'livewire:') : null;

            $version = $n['meta']['version'] ?? null;
            $isIntent = in_array($actionUrl, ['ui.stack.push', 'pulse.analyze']);

            $n['ui_action_type'] = match (true) {
                $isIntent => 'intent',
                $isLivewire => 'livewire',
                ! empty($n['resolved_action_url']) => 'link',
                default => 'none'
            };

            $n['ui_version'] = $version;
            $n['ui_livewire_action'] = $livewireAction;

            // CSS Mapping Logic (Branch by display_mode)
            if ($displayMode === 'notice') {
                // Toast-like style for notices
                $n['ui_style_classes'] = match ($style) {
                    'success' => 'bg-green-400/25 text-green-100',
                    'info' => 'bg-blue-400/25 text-blue-100',
                    'warning' => 'bg-amber-400/25 text-amber-100',
                    'danger' => 'bg-red-700/10 text-red-100',
                    'intelligence' => 'bg-blue-400/50 text-zinc-800',
                    default => 'bg-violet-400/25 text-violet-100',
                };
            } else {
                // Banner-like style for alerts
                $n['ui_style_classes'] = match ($style) {
                    'success' => 'bg-teal-800/60',
                    'info' => 'bg-blue-800/60',
                    'warning' => 'bg-orange-800/60',
                    'danger' => 'bg-red-800/60 ',
                    default => 'bg-violet-800/60',
                };
            }

            $n['ui_icon_text_classes'] = match ($style) {
                'success' => 'text-green-400',
                'info' => 'text-blue-400',
                'warning' => 'text-orange-400',
                'danger' => 'text-red-400',
                'intelligence' => 'text-blue-400',
                default => 'text-violet-400',
            };

            $n['ui_heading_classes'] = match ($style) {
                // 'success' => 'text-zinc-100',
                // 'info' => 'text-zinc-100',
                // 'warning' => 'text-zinc-100',
                // 'danger' => 'text-zinc-100',
                // 'intelligence' => 'text-zinc-100',
                default => 'text-zinc-100',
            };

            $n['ui_icon'] = 'phosphor-'.$icon;
            $n['ui_actions'] = $n['ui_actions'] ?? [];

            return $n;
        }, $merged);

        // Split by display_mode
        $this->alerts = array_filter($processed, fn ($n) => ($n['display_mode'] ?? 'alert') === 'alert');
        $this->notices = array_filter($processed, fn ($n) => ($n['display_mode'] ?? '') === 'notice');
    }

    public function mount(): void
    {
        if ($user = auth()->user()) {
            app(SyncOnStartService::class)->triggerForUser($user);
        }

        $this->loadNotifications();
    }

    /**
     * 🧩 UNIVERSAL ACTION HANDLER (Interaction Engine)
     */
    public function handleAction(string $id): void
    {
        $notification = collect(array_merge($this->alerts, $this->notices))->firstWhere('id', $id);
        if (! $notification) {
            return;
        }

        $actionIntent = $notification['action_url'] ?? '';
        $params = $notification['action_params'] ?? [];

        // Map of "Intent" -> "Handler"
        $intentHandlers = [
            'ui.stack.push' => fn ($p) => $this->dispatch('ui.stack.push', $p),
            'pulse.analyze' => fn ($p) => $this->dispatch('ui.stack.push', [
                'viewer' => 'intelligence',
                'key' => $p['key'] ?? null,
            ]),
            // Ready for: 'ui.tour.start', 'ui.spotlight.show', etc.
        ];

        if (isset($intentHandlers[$actionIntent])) {
            $intentHandlers[$actionIntent]($params);

            return;
        }

        // Fallback: Legacy/Special behaviors
        $this->handleLegacyAction($notification);
    }

    /**
     * Internal bridge for complex or legacy notification types.
     */
    protected function handleLegacyAction(array $notification): void
    {
        $type = $notification['ui_action_type'] ?? 'none';

        if ($type === 'livewire') {
            $action = $notification['ui_livewire_action'] ?? '';
            $allowedActions = ['dismiss', 'loadNotifications'];

            if (in_array($action, $allowedActions)) {
                $this->{$action}();
            } else {
                Log::warning("Unauthorized legacy action attempted: {$action}");
            }
        }
    }

    public function dismiss(string|int $id): void
    {
        if (is_numeric($id)) {
            // 🗄️ Database Notification Dismissal
            app(NotificationService::class)->markAsRead((int) $id, auth()->id());
        }

        $this->loadNotifications();
    }

    public function render()
    {
        return view('livewire.notification-center');
    }
}
