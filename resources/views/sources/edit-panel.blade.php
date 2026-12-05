<x-ui.page variant="overlay">
  <x-ui.page.header>
    <x-sources.meta :maxLength="24" :source="$source->toArray()" variant="heading" size="xl" avatarSize="md" />

    <x-slot:actions>
      <div class="flex items-center gap-2 -translate-y-0.5 shrink-0">
        <flux:button variant="ghost" size="sm" square x-on:click="$dispatch('close-panel')"
          title="Cancel" aria-label="Cancel">
          <x-phosphor-arrow-u-up-left class="size-5" />
        </flux:button>
        <flux:button variant="ghost" size="sm" square type="submit" form="edit-source-form"
          title="Save changes" aria-label="Save changes">
          <x-phosphor-check class="size-5" />
        </flux:button>
      </div>
    </x-slot:actions>
  </x-ui.page.header>

  <x-ui.page.sections>
    <livewire:sources.modals.edit :source="$source" />
  </x-ui.page.sections>
</x-ui.page>
