@props([
    'source',
    'context'
    //'storeName' => 'sourcesCountStore', // default: sources list
])

@php
  $store = $storeName; // Alpine store name
@endphp

<div

  class="source-item group px-3 ml-2 py-1.5 mb transition-all rounded-md hover:bg-white/[7%] relative overflow-hidden cursor-pointer"
  :class="{
      'bg-white/10': $wire.selectedSource === {{ $source->id }},
      'editing': $store.contextMenu.editingSource === {{ $source->id }}
  }"
  x-data="{
      clickTimer: null,
      {{-- context: '{{ $context }}', --}}
     
      get isEditing() {
          return $store.contextMenu.editingSource === {{ $source->id }};
      },
  
      init() {
          // Focus input when edit mode becomes active
          this.$watch('isEditing', (editing) => {
              if (editing) {
                  console.log('Source {{ $source->id }} entered edit mode');
                  this.$nextTick(() => {
                      const editInput = this.$el.querySelector('.edit-input');
                      if (editInput) {
                          editInput.focus();
                          editInput.select();
                      }
                  });
              }
          });
      }
  }"
  x-on:click.prevent="
    clearTimeout(clickTimer);

    // Ignore clicks while in edit mode
    if ($store.contextMenu.editingSource === {{ $source->id }}) {
        return;
    }

    clickTimer = setTimeout(() => {
        if (!$store.contextMenu.editingSource) {
            $wire.selectedSource = {{ $source->id }};
            window.Livewire.navigate('{{ route('sources.updates.index', $source->id) }}')
        }
    }, 250);
    "
  x-on:dblclick.stop="
        clearTimeout(clickTimer);
        $store.contextMenu.startEditing(
        {{ $source->id }}, 
        '{{ addslashes($source->source_name) }}',
        '{{ $context }}',
        )
    ">

  <!-- Normal view -->
  <template x-if="!isEditing">
    <div class="flex items-center justify-between">
      <div class="flex items-center space-x-2 min-w-0 flex-1">
        <x-avatar :name="$source->source_name" :domain="$source->primary_domain" size="xs" />
        <flux:text class="text-sm">{{ Str::limit($source->source_name, 20, '...') }}</flux:text>
      </div>

      <div class="flex gap-2 items-center">
        <!-- Context menu trigger -->
        <button 
          class="opacity-0 group-hover:opacity-100 transition-opacity p-1 hover:bg-white/10 rounded"
          x-on:click.stop="
          $store.contextMenu.open({{ $source->id }}, 
          '{{ addslashes($source->source_name) }}', 
          {{ $source->is_disabled ? 'true' : 'false' }}, 
          {{ $source->is_pinned ? 'true' : 'false' }}, 
          {{ $source->is_favorite ? 'true' : 'false' }}, 
          '{{ $context }}',
          $event
          )"
          >
          <x-phosphor-dots-three class="w-4 h-4 text-zinc-400" />
        </button>

        @if ($source->is_disabled)
          {{-- UI Update: Muted indicator changed to eye-slash --}}
          <x-phosphor-eye-slash class="text-amber-600 size-4" />
          @else
            {{-- <flux:text class="text-xs text-zinc-500"
            x-show="Alpine.store('{{ $store }}')?.getCount({{ $source->id }}) > 0"
            x-text="Alpine.store('{{ $store }}')?.getCount({{ $source->id }}) ?? 0">
          </flux:text> --}}

            {{-- <div 
            x-data="{ count: 0 }" 
            x-init="count = Alpine.store('{{ $store }}')?.getCount({{ $source->id }}) ?? 0"
            x-effect="count = Alpine.store('{{ $store }}')?.getCount({{ $source->id }}) ?? 0"
            >
              <flux:text x-show="count > 0" x-text="count" class="text-xs text-zinc-500"></flux:text>
            </div> --}}

           <div 
                x-data="{ counts: { unread: 0 } }"
                x-init="
                    const store = Alpine.store('listStores').get('favorites');
                    counts = store?.getCount({{ $source->id }}) ?? { unread: 0 };

                    {{-- document.addEventListener('increment:favorites:{{ $source->id }}', () => {
                        counts = store.getCount({{ $source->id }}) ?? { unread: 0 };
                    }); --}}

                    document.addEventListener('store:favorites:ready', () => {
                        counts = store.getCount({{ $source->id }}) ?? { unread: 0 };
                    });
                "
                x-effect="
                    const store = Alpine.store('listStores').get('favorites');
                    if (store) {
                        counts = store.getCount({{ $source->id }}) ?? { unread: 0 };
                    }
                "
            >
            <flux:text 
              x-show="counts.unread > 0" 
              x-text="`${counts.unread}`" 
              class="text-xs text-zinc-500">
          </flux:text>
          </div>




        @endif
      </div>
    </div>
  </template>

  <!-- Edit mode - shown only for the active source -->
  <template x-if="isEditing">
    <div class="edit-mode">
      <input type="text"
        class="edit-input w-full px-2 py-1 text-sm bg-zinc-700 border border-zinc-600 rounded text-white"
        x-model="$store.contextMenu.editName" @keydown.enter="$store.contextMenu.saveEdit()"
        @keydown.escape="$store.contextMenu.cancelEditing()" @blur="$store.contextMenu.cancelEditing()">
    </div>
  </template>
</div>
