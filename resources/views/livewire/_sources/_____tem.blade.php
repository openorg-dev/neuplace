@props([
    'source',
    //'storeName' => 'sourcesCountStore', // default: sources list
])

@php
  $store = $storeName;
@endphp

<div wire:key="source-{{ $source->id }}"
  class="source-item group px-3 ml-2 py-1.5 mb transition-all rounded-md hover:bg-white/[7%] relative overflow-hidden cursor-pointer"
  :class="{ 'bg-white/10': $wire.selectedSource === {{ $source->id }} }" x-data="{ clickTimer: null }"
  x-on:click.prevent="
        clearTimeout(clickTimer);
        clickTimer = setTimeout(() => {
            if ($store.contextMenu.editingSource !== {{ $source->id }}) {
                $wire.selectedSource = {{ $source->id }};
                window.Livewire.navigate('{{ route('sources.show', $source->id) }}')
            }
        }, 250);
    "
  x-on:dblclick.stop="
        clearTimeout(clickTimer);
        $store.contextMenu.startEditing({{ $source->id }}, '{{ addslashes($source->source_name) }}')
    ">
  <div class="relative z-10 transform-gpu flex items-center justify-between"
    x-show="$store.contextMenu.editingSource !== {{ $source->id }}">

    {{-- Source info --}}
    <div class="flex items-center space-x-2">
      {{-- <x-avatar name="{{ $source->source_name }}" domain="{{ $source->primary_domain }}" size="xs"
        class="text-zinc-200" /> --}}

      {{-- <x-avatar :name="$source->name" :domain="$source->domain" :size="'md'" :img-url="(new \App\View\Components\Avatar($source->name, $source->domain))->imgUrl" /> --}}
      <x-avatar :name="$source->source_name" :domain="$source->primary_domain" size="xs" />

      <flux:text class="text-sm">{{ Str::limit($source->source_name, 20, '...') }}</flux:text>
    </div>

    {{-- Unread count --}}
    <div class="flex items-center space-x-1">

      {{-- <flux:button 
      variant="ghost" size="xs" icon="chevron-down" 
      class="opacity-0 group-hover:opacity-100 transition-opacity duration-200"
      x-on:click.stop="$store.contextMenu.open(
          '{{ $source->id }}',
          '{{ $source->source_name }}',
          {{ $source->is_disabled ? 'true' : 'false' }},
          {{ $source->is_pinned ? 'true' : 'false' }},
          {{ $source->is_favorite ? 'true' : 'false' }},
          $event
      )"></flux:button> --}}


      <button
        x-on:click.stop="
          window.dispatchEvent(
            new CustomEvent('context-action', {
              detail: { 
                position: { 
                  x: $el.getBoundingClientRect().left, 
                  y: $el.getBoundingClientRect().bottom 
                },
                targetId: {{ $source->id }},
                actions: [
                  { name: 'favorite', label: '{{ $source->isFavorited() ? 'Unfavorite' : 'Favorite' }}', event: 'toggle-favorite' },
                  { name: 'rename', label: 'Rename', event: 'rename-source' },
                  { name: 'remove', label: 'Remove', event: 'remove-source' },
                ]
              }
            })
          )
        "
        class="opacity-0 group-hover:opacity-100 transition-opacity duration-200">
        <x-phosphor-dots-three-outline-vertical class="w-4 h-4" />
      </button>



      @if ($source->is_disabled)
        <x-phosphor-speaker-x class="text-amber-600 size-4" />
        @else
          {{-- <flux:text class="text-xs text-zinc-500"
            x-show="Alpine.store('{{ $store }}')?.getCount({{ $source->id }}) > 0"
            x-text="Alpine.store('{{ $store }}')?.getCount({{ $source->id }}) ?? 0">
          </flux:text> --}}

          <div x-data="{ count: 0 }" x-init="count = Alpine.store('{{ $store }}')?.getCount({{ $source->id }}) ?? 0"
            x-effect="count = Alpine.store('{{ $store }}')?.getCount({{ $source->id }}) ?? 0">
            <flux:text x-show="count > 0" x-text="count" class="text-xs text-zinc-500"></flux:text>
          </div>
      @endif
    </div>
  </div>

  <!-- Rename Mode -->
  {{-- <flux:input.group x-cloak x-show="$store.contextMenu.editingSource === {{ $source->id }}">
    <div x-data class="flex-1">
      <flux:input size="xs" x-model="$store.contextMenu.editName" x-ref="editInput-{{ $source->id }}"
        placeholder="Source name" x-on:keydown.enter="$store.contextMenu.saveEdit()"
        x-on:keydown.escape="$store.contextMenu.cancelEditing()" x-init=" if ($store.contextMenu.editingSource === {{ $source->id }}) {
             $nextTick(() => {
                 $el.focus();
                 $el.select();
             });
         }
         $watch('$store.contextMenu.editingSource', (value) => {
             if (value === {{ $source->id }}) {
                 $nextTick(() => {
                     $el.focus();
                     $el.select();
                 });
             }
         })" x-on:focus="$el.select()"
        x-on:blur="setTimeout(() => { 
                  if ($store.contextMenu.editingSource === {{ $source->id }}) 
                      $store.contextMenu.cancelEditing() 
              }, 150)" />
    </div>

    <flux:button size="xs" x-on:click="$store.contextMenu.saveEdit()">
      <x-phosphor-check-bold class="size-4" />
    </flux:button>
  </flux:input.group> --}}

  <div>
    <template x-if="$wire.editingSourceId === {{ $source->id }}">
      <input
        type="text"
        class="bg-zinc-800 border border-zinc-700 rounded px-2 py-1 text-sm text-white w-full"
        wire:model.defer="sources.{{ $loop->index }}.source_name"
        x-on:keydown.enter="$wire.saveRename({{ $source->id }}, $el.value)"
        x-on:blur="$wire.saveRename({{ $source->id }}, $el.value)"
      />
    </template>
  </div>

</div>
