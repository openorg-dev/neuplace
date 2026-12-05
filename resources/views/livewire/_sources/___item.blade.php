<div class="source-item group px-3 ml-2 py-1.5 mb transition-all rounded-md hover:bg-white/[7%] relative overflow-hidden cursor-pointer"
  :class="{ 'bg-white/10': $wire.selectedSource === {{ $source->id }} }" x-data="{
      clickTimer: null
  }"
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

  <!-- Foreground content -->
  <div class="relative z-10 transform-gpu">

    <div class="flex items-center justify-between" x-show="$store.contextMenu.editingSource !== {{ $source->id }}">

      <div class="flex w-full items-center space-x-2">
        {{-- <flux:avatar src="{{ $source->source_icon ?? '' }}" name="{{ $source->source_name ?? 'Unkown' }}" color="zinc" size="xs" class="text-zinc-200" /> --}}

        {{-- <img src="{{ $source->source_icon ?? '' }}" class="size-5 bg-zinc-600" alt=""> --}}

        <x-avatar {{-- src="{{ $source->source_icon ?? '' }}"  --}} name="{{ $source->source_name }}" domain="{{ $source->primary_domain }}"
          size="xs" {{-- color="zinc"  --}} class="text-zinc-200" />

        <flux:text class="text-sm">{{ Str::limit($source->source_name, 20, '...') }}</flux:text>

        {{-- @if ($source->muted_pinned)
          <x-phosphor-push-pin-simple class="w-4 h-4 text-blue-400 ml-2" />
        @endif --}}
      </div>

      <div class="flex items-center space-x-1">


        {{-- <button class="opacity-0 group-hover:opacity-100 transition-opacity duration-200 p-1 rounded hover:bg-white/10"
          x-on:click.stop="$store.contextMenu.open(
            {{ $source->id }}, 
            '{{ addslashes($source->source_name) }}', 
            {{ $source->is_disabled ? 'true' : 'false' }}, 
            {{ $source->is_pinned ? 'true' : 'false' }},
            {{ $source->is_favorite ? 'true' : 'false' }}, 
            $event)">
          <x-phosphor-caret-down class="size-3 text-zinc-400" />
        </button> --}}

      <flux:button 
      variant="ghost" size="xs" icon="chevron-down" 
      class="opacity-0 group-hover:opacity-100 transition-opacity duration-200"
      x-on:click.stop="$store.contextMenu.open(
          '{{ $source->id }}',
          '{{ $source->source_name }}',
          {{ $source->is_disabled ? 'true' : 'false' }},
          {{ $source->is_pinned ? 'true' : 'false' }},
          {{ $source->is_favorite ? 'true' : 'false' }},
          $event
      )"></flux:button>

        {{-- <button class="opacity-0 group-hover:opacity-100 transition-opacity duration-200 p-1 rounded hover:bg-white/10"
          x-on:click.stop="$store.contextMenu.open(
              @js($source->id),
              @js($source->source_name),
              @js((bool) $source->is_disabled),
              @js((bool) $source->is_pinned),
              @js((bool) $source->is_favorite),
              $event
          )">
          <x-phosphor-caret-down class="size-3 text-zinc-400" />
        </button> --}}

        {{-- <button class="opacity-0 group-hover:opacity-100 transition-opacity duration-200 p-1 rounded hover:bg-white/10"
          x-on:click.stop="$store.unreadCounts.openContextMenu(
              {{ $source->id }}, 
              '{{ addslashes($source->source_name) }}', 
              {{ $source->is_disabled ? 'true' : 'false' }}, 
              {{ $source->is_pinned ? 'true' : 'false' }}, 
              $event)">
          <x-phosphor-caret-down class="size-3 text-zinc-400" />
        </button> --}}

        {{-- <flux:badge         
        class="text-xs text-zinc-400"
        x-show="$store.unreadCounts.getCount({{ $source->id }}) > 0" 
        x-text="$store.unreadCounts.getCount({{ $source->id }})"
        ></flux:badge> --}}

        @if ($source->is_disabled)
          <x-phosphor-speaker-x class="text-amber-600 size-4" />
        @else
          <flux:text class="text-xs text-zinc-500" x-show="$store.unreadCounts.getCount({{ $source->id }}) > 0"
            x-text="$store.unreadCounts.getCount({{ $source->id }})">
          </flux:text>
        @endif




      </div>
    </div>

    <!-- Rename Mode -->
    <flux:input.group x-cloak x-show="$store.contextMenu.editingSource === {{ $source->id }}">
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
    </flux:input.group>

  </div>
</div>
