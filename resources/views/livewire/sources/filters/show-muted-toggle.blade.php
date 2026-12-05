<div wire:click="toggleShowMuted"
  class="flex items-center gap-3 px-3 py-1.5 rounded-md  min-w-[120px] justify-between cursor-pointer transition-colors group">
  <div class="flex items-center gap-2">
    <flux:text class="text-sm">Show muted</flux:text>
    <flux:icon name="loading" variant="micro" class="" wire:loading wire:target="toggleShowMuted, showDisabledSources" />
  </div>

  <flux:switch size="sm" wire:model.live="showDisabledSources" x-on:click.stop="" />
</div>