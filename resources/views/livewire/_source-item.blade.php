{{-- resources/views/livewire/source-item.blade.php --}}
<div wire:key="source-item-{{ $source->id }}"
  class="source-item group px-3 ml-2 py-1.5 mb transition-all rounded-md hover:bg-white/[7%] relative overflow-hidden cursor-pointer"
  x-data="{ clickTimer: null }"
  x-on:click.prevent="
        clearTimeout(clickTimer);
        clickTimer = setTimeout(() => {
            if (!@entangle('showEditInput').live) {
                window.Livewire.navigate('{{ route('sources.show', $source->id) }}')
            }
        }, 250);
    "
  x-on:dblclick.stop="
        clearTimeout(clickTimer);
        $wire.startRename();
    ">

  @if (!$showEditInput)
    {{-- Normal View --}}
    <div class="relative z-10 flex items-center justify-between">
      <div class="flex items-center space-x-2 min-w-0 flex-1">
        <x-avatar :name="$source->source_name" :domain="$source->primary_domain" :imgUrl="$source->source_icon" size="xs" />
        <flux:text class="text-sm truncate" title="{{ $source->source_name }}">
          {{ Str::limit($source->source_name, 20, '...') }}
        </flux:text>
      </div>

      <div class="flex items-center space-x-1 flex-shrink-0">
        {{-- Context Menu --}}
        <button
          x-on:click.stop="
            window.dispatchEvent(new CustomEvent('context-action', {
                detail: { 
                    position: { x: $el.getBoundingClientRect().left, y: $el.getBoundingClientRect().bottom },
                    targetId: {{ $source->id }},
                    actions: [
                        { 
                            name: 'favorite', 
                            label: '{{ $source->is_favorited ? 'Unfavorite' : 'Favorite' }}', 
                            event: 'toggle-favorite' 
                        },
                        { name: 'rename', label: 'Rename', event: 'start-rename' },
                        { name: 'remove', label: 'Remove', event: 'remove-source' },
                    ]
                }
            }));
          "
          class="opacity-0 group-hover:opacity-100 transition-opacity duration-200">
          <x-phosphor-dots-three-outline-vertical class="w-4 h-4" />
        </button>

        {{-- Unread Count / Muted Icon --}}
        @if ($source->is_disabled)
          <x-phosphor-speaker-x class="text-amber-600 size-4 flex-shrink-0" />
        @else
          <div x-data="{ count: 0 }" x-init="count = Alpine.store('{{ $storeName }}')?.getCount({{ $source->id }}) ?? 0"
            x-effect="count = Alpine.store('{{ $storeName }}')?.getCount({{ $source->id }}) ?? 0">
            <flux:text x-show="count > 0" x-text="count" class="text-xs text-zinc-500 flex-shrink-0"></flux:text>
          </div>
        @endif
      </div>
    </div>
  @else
    {{-- Edit View --}}
    <div class="flex space-x-1 items-center">
      <input type="text" wire:model="editingName"
        class="bg-zinc-800 border border-zinc-700 rounded px-2 py-1 text-sm text-white w-full"
        wire:keydown.enter="saveRename" wire:keydown.escape="cancelRename" x-data x-ref="editInput"
        x-init="$nextTick(() => {
            $el.focus();
            $el.select();
        });" />

      <flux:button size="xs" type="button" wire:click="saveRename">
        <x-phosphor-check-bold class="size-5" />
      </flux:button>
    </div>
  @endif
</div>
