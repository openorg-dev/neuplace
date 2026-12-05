<section class="w-full">
  <x-ui.settings.group-title>{{ __('Edit source') }}</x-ui.settings.group-title>
  <x-ui.settings.card>
    <form id="edit-source-form" method="post" wire:submit="save" class="w-full divide-y divide-white/5">
      @csrf

      @if ($source && $source->exists)
        <x-ui.settings.group>

          <x-ui.settings.row title="Name">
            <x-slot:descriptionSlot>
              <div class="w-full">
                <flux:field>
                  <flux:input size="sm" wire:model.live="name" type="text" placeholder="Source name"
                    maxlength="100" minlength="2" required />
                  <flux:error name="name" />
                </flux:field>
              </div>
            </x-slot:descriptionSlot>
          </x-ui.settings.row>

          <x-ui.settings.row title="URL">
            <x-slot:descriptionSlot>
              @if ($source->is_youtube)
                <div class="flex items-center gap-2 min-w-0">
                  <flux:text class="truncate min-w-0">https://{{ preg_replace('#^https?://#', '', $url) }}</flux:text>
                  <flux:button as="a" variant="ghost" size="sm" square target="_blank" rel="noopener noreferrer"
                    title="Open in new tab" x-bind:href="'https://' + String($wire.url || '').replace(/^https?:\/\//, '')">
                    <x-phosphor-arrow-square-out class="size-4" />
                  </flux:button>
                </div>
              @else
                <flux:field>
                  <flux:input.group>
                    <flux:input.group.prefix>https://</flux:input.group.prefix>
                    <flux:input size="sm" wire:model.live="url" placeholder="example.com"
                      maxlength="255" minlength="2" required />
                    <flux:button as="a" variant="ghost" size="sm" square target="_blank" rel="noopener noreferrer"
                      title="Open in new tab" x-bind:href="'https://' + String($wire.url || '').replace(/^https?:\/\//, '')">
                      <x-phosphor-arrow-square-out class="size-4" />
                    </flux:button>
                  </flux:input.group>
                  <flux:error name="url" />
                </flux:field>
              @endif
            </x-slot:descriptionSlot>
          </x-ui.settings.row>
        </x-ui.settings.group>

        {{-- Purpose is shown here because it stands alone on the source details screen, whereas it is hidden in lists and headers to avoid confusion beside clickable topic pills. --}}
        @if (auth()->user()?->usesAutoTagging() && ($source->topic || $source->purpose))
          <x-ui.settings.group>
            <x-ui.settings.row title="How this source is described">
              <x-slot:descriptionSlot>
                <x-sources.tags :source="$source->toArray()" size="sm" asButton="true" :showPurpose="true" />
              </x-slot:descriptionSlot>
            </x-ui.settings.row>
          </x-ui.settings.group>
        @endif
      @else
        <x-ui.settings.row title="Loading..." />
      @endif

    </form>
  </x-ui.settings.card>
</section>
