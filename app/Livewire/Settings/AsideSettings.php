<?php

declare(strict_types=1);

namespace App\Livewire\Settings;

use App\Services\AsidePreferenceService;
use App\Services\Tagging\TaggingVocabulary;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Component;

class AsideSettings extends Component
{
    /** @var array<int, array{type: string, enabled: bool, topics?: array<int, string>, title?: ?string}> */
    public array $widgets = [];

    /** Rebuilds the switches when their state changes outside this component. */
    public int $revision = 0;

    public bool $showPulse = true;

    public bool $showSpotlight = true;

    public bool $editingCustom = false;

    public string $customTitle = '';

    /** @var array<int, string> */
    public array $customTopics = [];

    public function mount(AsidePreferenceService $asidePreferences): void
    {
        $user = Auth::user();
        $this->widgets = $asidePreferences->forUser($user);
        $this->showPulse = $user?->showsPulse() ?? true;
        $this->showSpotlight = $user?->showsSpotlight() ?? true;
    }

    #[On('tagging-preference-changed')]
    public function refreshWidgets(AsidePreferenceService $asidePreferences): void
    {
        unset($this->usesAutoTagging);
        $this->widgets = $asidePreferences->forUser(Auth::user());
        $this->revision++;

        if (! $this->usesAutoTagging) {
            $this->cancelCustomEditor();
        }
    }

    public function togglePulse(): void
    {
        $this->showPulse = ! $this->showPulse;
        $this->persistHomeFeed('pulse', $this->showPulse);
    }

    public function toggleSpotlight(): void
    {
        $this->showSpotlight = ! $this->showSpotlight;
        $this->persistHomeFeed('spotlight', $this->showSpotlight);
    }

    private function persistHomeFeed(string $key, bool $value): void
    {
        $user = Auth::user();
        if (! $user) {
            return;
        }

        $fresh = $user->fresh();
        $homeFeed = is_array($fresh?->preferences['home_feed'] ?? null) ? $fresh->preferences['home_feed'] : [];
        $homeFeed[$key] = $value;

        $user->setPreference('home_feed', $homeFeed);
        $this->showPulse = $user->showsPulse();
        $this->showSpotlight = $user->showsSpotlight();

        $this->dispatch('home-feed-updated');
    }

    #[Computed]
    public function usesAutoTagging(): bool
    {
        return Auth::user()?->usesAutoTagging() ?? false;
    }

    /**
     * @return array<int, array{key: string, label: string}>
     */
    #[Computed]
    public function tagOptions(): array
    {
        return app(AsidePreferenceService::class)->browsableTagOptions();
    }

    #[Computed]
    public function hasCustomWidget(): bool
    {
        return collect($this->widgets)->contains('type', 'topics');
    }

    public function toggleWidget(int $index): void
    {
        if (! isset($this->widgets[$index])) {
            return;
        }

        $type = $this->widgets[$index]['type'] ?? null;
        $requiresAutoTagging = is_string($type) && (bool) config("asides.widgets.{$type}.requires_auto_tagging", false);
        if ($requiresAutoTagging && ! $this->usesAutoTagging) {
            return;
        }

        $this->widgets[$index]['enabled'] = ! (bool) ($this->widgets[$index]['enabled'] ?? true);
        $this->persist();
    }

    public function moveUp(int $index): void
    {
        if ($index <= 0 || ! isset($this->widgets[$index])) {
            return;
        }

        $tmp = $this->widgets[$index - 1];
        $this->widgets[$index - 1] = $this->widgets[$index];
        $this->widgets[$index] = $tmp;
        $this->widgets = array_values($this->widgets);

        $this->persist();
    }

    public function moveDown(int $index): void
    {
        if ($index >= count($this->widgets) - 1 || ! isset($this->widgets[$index])) {
            return;
        }

        $tmp = $this->widgets[$index + 1];
        $this->widgets[$index + 1] = $this->widgets[$index];
        $this->widgets[$index] = $tmp;
        $this->widgets = array_values($this->widgets);

        $this->persist();
    }

    public function openCustomEditor(): void
    {
        if (! $this->usesAutoTagging) {
            return;
        }

        $existing = collect($this->widgets)->firstWhere('type', 'topics');
        $this->customTitle = (string) ($existing['title'] ?? '');
        $this->customTopics = $existing['topics'] ?? [];
        $this->editingCustom = true;
        $this->resetErrorBag();
    }

    public function cancelCustomEditor(): void
    {
        $this->editingCustom = false;
        $this->resetErrorBag();
    }

    public function toggleCustomTopic(string $key): void
    {
        if (in_array($key, $this->customTopics, true)) {
            $this->customTopics = array_values(array_diff($this->customTopics, [$key]));

            return;
        }

        if (count($this->customTopics) >= AsidePreferenceService::MAX_CUSTOM_TOPICS) {
            return;
        }

        $this->customTopics[] = $key;
    }

    public function saveCustomWidget(AsidePreferenceService $asidePreferences): void
    {
        if (! $this->usesAutoTagging) {
            return;
        }

        $this->resetErrorBag();

        $title = trim($this->customTitle);
        if (mb_strlen($title) > AsidePreferenceService::MAX_TITLE_LENGTH) {
            $this->addError('customTitle', __('Title may not exceed :max characters.', ['max' => AsidePreferenceService::MAX_TITLE_LENGTH]));

            return;
        }

        if (count($this->customTopics) < 1 || count($this->customTopics) > AsidePreferenceService::MAX_CUSTOM_TOPICS) {
            $this->addError('customTopics', __('Select between 1 and :max topics.', ['max' => AsidePreferenceService::MAX_CUSTOM_TOPICS]));

            return;
        }

        $candidate = $this->widgets;
        $existingIndex = collect($candidate)->search(fn (array $w) => $w['type'] === 'topics');

        $newWidget = [
            'type' => 'topics',
            'enabled' => $existingIndex !== false ? ($candidate[$existingIndex]['enabled'] ?? true) : true,
            'topics' => array_values($this->customTopics),
            'title' => $title === '' ? null : $title,
        ];

        if ($existingIndex !== false) {
            $candidate[$existingIndex] = $newWidget;
        } else {
            $candidate[] = $newWidget;
        }

        $this->widgets = $asidePreferences->validateAndNormalize($candidate);
        $this->persist();
        $this->editingCustom = false;
    }

    public function removeCustomWidget(): void
    {
        $this->widgets = array_values(array_filter(
            $this->widgets,
            fn (array $w) => $w['type'] !== 'topics',
        ));
        $this->editingCustom = false;
        $this->persist();
    }

    public function topicSummaryLabel(array $topics): string
    {
        $vocabulary = app(TaggingVocabulary::class);

        return collect($topics)
            ->map(fn (string $key) => $vocabulary->tagLabel($key) ?? $key)
            ->implode(', ');
    }

    private function persist(): void
    {
        $user = Auth::user();
        if (! $user) {
            return;
        }

        $candidate = $this->widgets;

        if (! $this->usesAutoTagging) {
            $widgetDefinitions = config('asides.widgets', []);
            $persisted = collect(app(AsidePreferenceService::class)->forUser($user->fresh()))
                ->keyBy('type');

            $candidate = array_values(array_filter(array_map(function ($widget) use ($widgetDefinitions, $persisted) {
                if (! is_array($widget)) {
                    return null;
                }

                $type = $widget['type'] ?? null;
                if (! is_string($type)) {
                    return $widget;
                }

                $def = $widgetDefinitions[$type] ?? null;
                if (! ($def['requires_auto_tagging'] ?? false)) {
                    return $widget;
                }

                if ($persisted->has($type)) {
                    return $persisted->get($type);
                }

                return ($def['customizable'] ?? false) ? null : $widget;
            }, $candidate)));
        }

        $validated = app(AsidePreferenceService::class)->validateAndNormalize($candidate);
        $this->widgets = $validated;
        $user->setPreference('aside', ['widgets' => $validated]);
        $this->dispatch('aside-preferences-updated');
    }

    public function render()
    {
        return view('livewire.settings.aside-settings');
    }
}
