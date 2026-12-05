<div wire:click="toggleUnread"
  class="flex items-center gap-3 px-3 py-1.5 rounded-md  min-w-[120px] justify-between cursor-pointer transition-colors group">
  <div class="flex items-center gap-2">
    <flux:text class="text-sm">Unread only</flux:text>
    <flux:icon name="loading" variant="micro" class="" wire:loading wire:target="toggleUnread, showUnreadOnly" />
  </div>

  <flux:switch size="sm" wire:model.live="showUnreadOnly" x-on:click.stop="" />

</div>