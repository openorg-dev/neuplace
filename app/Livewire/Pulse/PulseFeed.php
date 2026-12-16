<?php

namespace App\Livewire\Pulse;

use App\Services\NotificationService;
use App\Services\Pulse\PulseActionService;
use App\Services\Pulse\PulseEventRepository;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Livewire\Attributes\On;
use Livewire\Component;

class PulseFeed extends Component
{
    public array $pulseInsights = [];

    public bool $hasRecentActivity = false;

    public bool $isLoading = false;

    public function getListeners()
    {
        $userId = auth()->id();

        return [
            "echo-private:user.{$userId},.sync.completed" => 'refreshPulse',
            'pulse-refresh-requested' => 'refreshPulse',
        ];
    }

    public function mount(): void
    {
        $this->loadPulseInsights();
    }

    #[On('refresh-pulse')]
    public function refreshPulse(): void
    {
        $this->loadPulseInsights();
    }

    public function loadPulseInsights(): void
    {
        $this->isLoading = true;

        try {
            $userId = auth()->id();
            $rawInsights = app(NotificationService::class)->getDynamicPulseInsightsViaRecon($userId);

            $this->pulseInsights = array_map(function ($n) {
                $style = $n['ui_config']['style'] ?? 'info';
                $icon = $n['ui_config']['icon'] ?? 'info-fill';
                if ($icon === 'bolt') {
                    $icon = 'lightning';
                }

                $n['ui_icon'] = 'phosphor-'.$icon;
                $n['ui_icon_text_classes'] = match ($style) {
                    'intelligence' => 'text-blue-400',
                    default => 'text-violet-400',
                };

                return $n;
            }, $rawInsights);

            $this->hasRecentActivity = empty($this->pulseInsights) && $userId
                ? app(PulseEventRepository::class)->hasRecentActivity($userId)
                : false;
        } catch (\Throwable $e) {
            Log::error('[PulseFeed] Load failure', ['exception' => $e]);
            $this->pulseInsights = [];
            $this->hasRecentActivity = false;
        } finally {
            $this->isLoading = false;
        }
    }

    public function handlePulseAction(string $id, int $actionIndex): void
    {
        $insight = collect($this->pulseInsights)->firstWhere('id', $id);
        if (! $insight) {
            return;
        }

        if ($actionIndex === -1) {
            $type = \App\Enums\PulseActionType::DISMISS->value;
            $payload = [];
        } else {
            if (! isset($insight['ui_actions'][$actionIndex])) {
                return;
            }
            $action = $insight['ui_actions'][$actionIndex];
            $type = $action['type'] ?? 'none';
            $payload = $action['payload'] ?? [];
        }

        // 🛡️ [SECURITY/PERSISTENCE] Ensure source_id is preserved if present in metadata
        if (! isset($payload['source_id']) && ! empty($insight['meta']['source_id'])) {
            $payload['source_id'] = $insight['meta']['source_id'];
        }

        // Intercept specific insight dismiss actions
        if ($type === 'dismiss' && $insight['meta']['pulse_key'] === 'youtube_new_channels') {
            \Illuminate\Support\Facades\Cache::forget('user_'.auth()->id().'_youtube_discoveries_v1');
        }

        $success = app(PulseActionService::class)->handle(
            auth()->user(),
            $insight['meta']['pulse_key'],
            $type,
            $payload
        );

        if ($success) {
            match ($type) {
                'open_url' => (! empty($payload['navigate']))
                  ? $this->redirect($payload['url'], navigate: true)
                  : $this->dispatch('ui.stack.push', $payload),
                'open_source' => (function () use ($payload) {
                    $sourceIdentifier = $payload['source_id'] ?? $payload['slug'] ?? null;
                    if ($sourceIdentifier) {
                        $this->dispatch('ui.stack.push', \App\Services\Viewer\SourcePayloadBuilder::build($sourceIdentifier, [
                            'from' => 'pulse',
                        ]));
                    }
                })(),
                'intent' => $this->dispatch('ui.stack.push', ['viewer' => 'intelligence', 'key' => $insight['meta']['pulse_key']]),
                'dismiss' => null, // Just reload
                default => null
            };

            if ($type === 'dismiss') {
                $this->pulseInsights = collect($this->pulseInsights)->reject(function ($insight) use ($id) {
                    return $insight['id'] === $id;
                })->values()->toArray();
                $this->hasRecentActivity = true;
            } else {
                $this->loadPulseInsights();
            }
        }
    }

    public function hideEmptyPulse(): void
    {
        $user = Auth::user();
        if ($user) {
            $prefs = $user->preferences ?? [];
            $prefs['dashboard']['hide_empty_pulse'] = true;
            $user->preferences = $prefs;
            $user->save();
            $this->dispatch('preferences-updated');
        }
    }

    public function render()
    {
        return view('livewire.pulse.pulse-feed');
    }
}
