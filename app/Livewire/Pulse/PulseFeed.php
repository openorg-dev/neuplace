<?php

namespace App\Livewire\Pulse;

use App\Domain\Feed\FeedContext;
use App\Domain\Feed\FeedSnapshotService;
use App\Domain\Feed\Pulse\PulseSection;
use App\Enums\PulseActionType;
use App\Services\Pulse\PulseActionService;
use App\Services\Pulse\PulseEventRepository;
use App\Services\Viewer\SourcePayloadBuilder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Livewire\Attributes\On;
use Livewire\Component;

class PulseFeed extends Component
{
    public array $pulseInsights = [];

    public bool $hasRecentActivity = false;

    public bool $isLoading = false;

    public bool $hasNewItems = false;

    /**
     * The list was still being built by another request when the page was entered; the view
     * polls until `loadPulseInsights` gets a real answer.
     */
    public bool $needsRetry = false;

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

    /**
     * A sync finished (or a refresh was requested): new candidates wait behind the banner,
     * the visible list does not move.
     */
    #[On('refresh-pulse')]
    public function refreshPulse(): void
    {
        $user = auth()->user();
        if (! $user) {
            return;
        }

        try {
            $this->hasNewItems = app(FeedSnapshotService::class)->refresh($user, app(PulseSection::class), new FeedContext);
        } catch (\Throwable $e) {
            Log::error('[PulseFeed] Refresh failure', ['exception' => $e]);
        }
    }

    /**
     * Banner click: read cards leave and the pending ones enter.
     */
    public function applyNewItems(): void
    {
        $user = auth()->user();
        if (! $user) {
            return;
        }

        try {
            $state = app(FeedSnapshotService::class)->swap($user, app(PulseSection::class), new FeedContext);
            if ($state['busy']) {
                // Another request is building the list: keep what is on screen and the banner.
                return;
            }

            $this->setCards($state['cards']);
            $this->hasNewItems = false;
        } catch (\Throwable $e) {
            Log::error('[PulseFeed] Swap failure', ['exception' => $e]);
        }
    }

    /**
     * Page entry: the snapshot is reused, with read and dismissed cards dropped.
     */
    public function loadPulseInsights(): void
    {
        $this->isLoading = true;

        try {
            $user = auth()->user();
            if (! $user || $user->isLearningSources()) {
                $this->needsRetry = false;
                $this->setCards([]);
                $this->hasNewItems = false;

                return;
            }

            $state = app(FeedSnapshotService::class)->enter($user, app(PulseSection::class), new FeedContext);
            $this->needsRetry = $state['busy'];
            if ($state['busy']) {
                return;
            }

            $this->setCards($state['cards']);
            $this->hasNewItems = $state['has_new'];
        } catch (\Throwable $e) {
            Log::error('[PulseFeed] Load failure', ['exception' => $e]);
            $this->pulseInsights = [];
            $this->hasRecentActivity = false;
            $this->hasNewItems = false;
        } finally {
            $this->isLoading = false;
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $notices
     */
    protected function setCards(array $notices): void
    {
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
        }, $notices);

        $userId = auth()->id();
        $this->hasRecentActivity = empty($this->pulseInsights) && $userId
            ? app(PulseEventRepository::class)->hasRecentActivity($userId)
            : false;
    }

    public function handlePulseAction(string $id, int $actionIndex): void
    {
        $insight = collect($this->pulseInsights)->firstWhere('id', $id);
        if (! $insight) {
            return;
        }

        if ($actionIndex === -1) {
            $type = PulseActionType::DISMISS->value;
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
            Cache::forget('user_'.auth()->id().'_youtube_discoveries_v1');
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
                        $this->dispatch('ui.stack.push', SourcePayloadBuilder::build($sourceIdentifier, [
                            'from' => 'pulse',
                        ]));
                    }
                })(),
                'intent' => $this->dispatch('ui.stack.push', ['viewer' => 'intelligence', 'key' => $insight['meta']['pulse_key']]),
                'dismiss' => null, // Just reload
                default => null
            };

            if ($type === 'dismiss') {
                app(FeedSnapshotService::class)->hide(auth()->user(), app(PulseSection::class), $insight['id']);
                $this->pulseInsights = collect($this->pulseInsights)->reject(function ($insight) use ($id) {
                    return $insight['id'] === $id;
                })->values()->toArray();
                $this->hasRecentActivity = true;
            } else {
                // The card stays where it is, dimmed; it leaves on the next page entry.
                $this->pulseInsights = array_map(
                    fn (array $card) => $card['id'] === $id ? array_merge($card, ['is_read' => true]) : $card,
                    $this->pulseInsights
                );
            }
        }
    }

    public function render()
    {
        return view('livewire.pulse.pulse-feed');
    }
}
