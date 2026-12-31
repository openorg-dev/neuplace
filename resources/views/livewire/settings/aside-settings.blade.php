<div class="flex flex-col gap-10">
  <x-ui.settings.group>
    <x-ui.settings.group-title>Feed</x-ui.settings.group-title>
    <x-ui.settings.card>
      <x-ui.settings.row
        title="Pulse"
        description="Signals about your sources and reading activity."
      >
        <x-slot:action>
          <flux:switch
            :checked="$showPulse"
            wire:click="togglePulse"
            aria-label="Pulse"
          />
        </x-slot:action>
      </x-ui.settings.row>

      <x-ui.settings.row
        title="Spotlight"
        description="Recommended unread updates on your home page."
      >
        <x-slot:action>
          <flux:switch
            :checked="$showSpotlight"
            wire:click="toggleSpotlight"
            aria-label="Spotlight"
          />
        </x-slot:action>
      </x-ui.settings.row>
    </x-ui.settings.card>
  </x-ui.settings.group>

  <x-ui.settings.group>
    <x-ui.settings.group-title>Sidebar</x-ui.settings.group-title>
    <x-ui.settings.card>
    @foreach ($widgets as $index => $widget)
      @php
        $type = $widget['type'];
        $def = config("asides.widgets.{$type}", []);
        $isTopicBased = (bool) ($def['requires_auto_tagging'] ?? false);
        $isDisabledByTagging = $isTopicBased && ! $this->usesAutoTagging;
        $isCustomizable = (bool) ($def['customizable'] ?? false);

        $fallbackTitle = $def['settings_label'] ?? $def['heading'] ?? $type;
        $title = ($widget['title'] ?? null) ?: __($fallbackTitle);

        if ($isDisabledByTagging) {
            $description = __('Enable "Describe my sources" in Content settings to use topic widgets.');
        } elseif ($isCustomizable) {
            $description = $this->topicSummaryLabel($widget['topics'] ?? []);
        } else {
            $description = __($def['description'] ?? '');
        }
      @endphp

      <x-ui.settings.row
        :title="$title"
        :description="$description"
        :disabled="$isDisabledByTagging"
        wire:key="aside-setting-row-{{ $type }}"
      >
        <x-slot:action>
          <div class="flex items-center gap-2">
            <flux:button
              variant="ghost"
              size="sm"
              square
              wire:click="moveUp({{ $index }})"
              :disabled="$index === 0"
              aria-label="Move up"
            >
              <x-phosphor-arrow-up class="size-4" />
            </flux:button>

            <flux:button
              variant="ghost"
              size="sm"
              square
              wire:click="moveDown({{ $index }})"
              :disabled="$index === count($widgets) - 1"
              aria-label="Move down"
            >
              <x-phosphor-arrow-down class="size-4" />
            </flux:button>

            @if ($isCustomizable)
              <flux:dropdown align="end">
                <flux:button
                  variant="ghost"
                  size="sm"
                  square
                  title="{{ __('Actions for :title', ['title' => $title]) }}"
                  aria-label="{{ __('Actions for :title', ['title' => $title]) }}"
                >
                  <x-phosphor-dots-three-bold class="size-4" />
                </flux:button>

                <flux:menu>
                  <flux:menu.item wire:click="openCustomEditor" :disabled="! $this->usesAutoTagging">
                    Edit topic widget
                  </flux:menu.item>
                  <flux:menu.separator />
                  <flux:menu.item variant="danger" wire:click="removeCustomWidget">
                    Remove topic widget
                  </flux:menu.item>
                </flux:menu>
              </flux:dropdown>
            @endif

            <flux:switch
              wire:key="aside-setting-switch-{{ $type }}-{{ $revision }}"
              :checked="(bool) ($widget['enabled'] ?? true)"
              wire:click="toggleWidget({{ $index }})"
              :disabled="$isDisabledByTagging"
            />
          </div>
        </x-slot:action>
      </x-ui.settings.row>
    @endforeach

    @if (config('asides.custom_topic_widget_enabled') && ! $this->hasCustomWidget && count($widgets) < \App\Services\AsidePreferenceService::MAX_WIDGETS)
      <x-ui.settings.row
        title="{{ __('Custom topic widget') }}"
        :description="$this->usesAutoTagging ? __('Show sources from topics you pick.') : __('Enable \'Describe my sources\' in Content settings to add a topic widget.')"
        :disabled="! $this->usesAutoTagging"
      >
        <x-slot:action>
          <flux:button
            variant="filled"
            size="sm"
            wire:click="openCustomEditor"
            :disabled="! $this->usesAutoTagging"
          >
            {{ __('Add topic widget') }}
          </flux:button>
        </x-slot:action>
      </x-ui.settings.row>
    @endif
    </x-ui.settings.card>
  </x-ui.settings.group>

  @if ($editingCustom)
    <x-ui.settings.card>
      <div class="px-6 py-4 space-y-6">
        <div class="space-y-2">
          <flux:heading>{{ $this->hasCustomWidget ? __('Edit topic widget') : __('Add topic widget') }}</flux:heading>
          <flux:text variant="subtle">{{ __('Pick 1 to 5 topics. Active sources from those topics will appear in your home sidebar.') }}</flux:text>
        </div>

        <div>
          <flux:input
            wire:model="customTitle"
            label="{{ __('Title (optional)') }}"
            placeholder="{{ __('Topics') }}"
            maxlength="{{ \App\Services\AsidePreferenceService::MAX_TITLE_LENGTH }}"
          />
          @error('customTitle')
            <flux:error>{{ $message }}</flux:error>
          @enderror
        </div>

        <div class="space-y-2">
          <div class="flex items-center justify-between">
            <flux:label>{{ __('Topics') }}</flux:label>
            <flux:text variant="subtle" class="tabular-nums">{{ count($customTopics) }} / {{ \App\Services\AsidePreferenceService::MAX_CUSTOM_TOPICS }}</flux:text>
          </div>

          <div class="flex flex-wrap gap-2">
            @foreach ($this->tagOptions as $option)
              @php
                $selected = in_array($option['key'], $customTopics, true);
              @endphp
              <flux:button
                size="sm"
                :variant="$selected ? 'filled' : 'ghost'"
                wire:click="toggleCustomTopic('{{ $option['key'] }}')"
                wire:key="topic-option-{{ $option['key'] }}"
              >
                {{ $option['label'] }}
              </flux:button>
            @endforeach
          </div>

          @error('customTopics')
            <flux:error>{{ $message }}</flux:error>
          @enderror
        </div>

        <div class="flex items-center justify-end gap-2">
          <flux:button variant="filled" wire:click="cancelCustomEditor">{{ __('Cancel') }}</flux:button>
          <flux:button variant="primary" wire:click="saveCustomWidget">{{ __('Save widget') }}</flux:button>
        </div>
      </div>
    </x-ui.settings.card>
  @endif
</div>
