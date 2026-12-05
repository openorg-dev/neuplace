@php

  $now = \Carbon\Carbon::now();

  $pinnedSources = $sources
      ->filter(fn($s) => (bool) $s->is_pinned)
      ->sortByDesc(fn($s) => $s->last_email_sent ?? $s->updated_at);

  $recentActiveSources = $sources
      ->filter(fn($s) => !(bool) $s->is_pinned && !(bool) $s->is_disabled)
      ->filter(fn($s) => $s->last_email_sent && \Carbon\Carbon::parse($s->last_email_sent) >= $now->copy()->subDay())
      ->sortByDesc(fn($s) => $s->last_email_sent ?? $s->updated_at);

  // Hidden Active Sources: no email received in the last 24 hours
  $hiddenActiveSources = $sources
      ->filter(fn($s) => !(bool) $s->is_pinned && !(bool) $s->is_disabled)
      ->filter(fn($s) => !$s->last_email_sent || \Carbon\Carbon::parse($s->last_email_sent) < $now->copy()->subDay())
      ->sortByDesc(fn($s) => $s->last_email_sent ?? $s->updated_at);

  $mutedSources = $sources
      ->filter(fn($s) => (bool) $s->is_disabled)
      ->sortByDesc(fn($s) => $s->last_email_sent ?? $s->updated_at);

  $initialCounts = $sources->mapWithKeys(fn($source) => [$source->id => (int) ($source->unread_count ?? 0)])->toArray();
@endphp


<div>
  {{-- Recent Active Sources --}}
  @if ($recentActiveSources->isNotEmpty())
    <div>
      @foreach ($recentActiveSources as $source)
        @include('livewire.sources.item', [
            'source' => $source,
            'storeName' => $storeName,
            'context' => $context,
            'keyPrefix' => $storeName,

        ])
        
        {{-- <livewire:source-item 
          :key="'recent-' . $source->id"
          :source="$source" 
          :storeName="$storeName" /> --}}
      @endforeach
    </div>
  @endif

  {{-- Hidden Active Sources (none in last 24h) --}}
  {{-- @if ($hiddenActiveSources->isNotEmpty())
    <div x-cloak class="mt-2">
      <flux:navlist.item
        x-on:click="$store.sourcesCountStore.showHiddenActive = !$store.sourcesCountStore.showHiddenActive"
        badge:color="orange"
        class="ml-3"
        >
        Inactive for 24+
      </flux:navlist.item>
      <div x-show="$store.sourcesCountStore.showHiddenActive" x-transition class="overflow-hidden mt-2">
        @foreach ($hiddenActiveSources as $source)
          @include('livewire.sources.item', ['source' => $source])
        @endforeach
        @if ($mutedSources->isNotEmpty())
          <div>
            @foreach ($mutedSources as $source)
              @include('livewire.sources.item', ['source' => $source])
            @endforeach
          </div>
        @endif
      </div>
    </div>
  @endif --}}


  <template x-teleport="body">
    <div x-cloak x-show="$store.contextMenu.isOpen"
      class="fixed z-[500] bg-zinc-800 border border-zinc-700 rounded-md shadow-lg py-1 min-w-[120px] context-menu"
      x-bind:style="'left: ' + $store.contextMenu.position.x + 'px; top: ' + $store.contextMenu.position.y + 'px'"
      x-on:mouseleave="$store.contextMenu.close()" x-on:click.outside="$store.contextMenu.close()">

      <template x-if="$store.contextMenu.sourceId">
        <div>

          <button class="w-full px-3 py-2 text-left text-sm hover:bg-white/10 flex items-center space-x-2"
            {{-- x-on:click="$wire.toggleFavorite($store.contextMenu.sourceId); $store.contextMenu.close()" --}} {{-- x-on:click="
              Livewire.dispatch('toggle-favorite', { sourceId: $store.contextMenu.sourceId });
              $store.contextMenu.close()
            " --}}
            x-on:click="
              document.dispatchEvent(new CustomEvent('frontend-toggle-favorite', { 
                detail: { 
                  sourceId: $store.contextMenu.sourceId,
                  isFavorite: $store.contextMenu.isFavorite 
                } 
              }));
              $store.contextMenu.close()
            ">
            <x-phosphor-heart class="w-4 h-4" />
            <span x-text="$store.contextMenu.isFavorite ? 'Unfavorite' : 'Favorite'"></span>
          </button>

          <!-- Rename -->
          <button class="w-full px-3 py-2 text-left text-sm hover:bg-white/10 flex items-center space-x-2"
            x-on:click="
            $store.contextMenu.startEditing(
            $store.contextMenu.sourceId, 
            $store.contextMenu.sourceName,
            $store.contextMenu.context
            )">
            <x-phosphor-text-aa class="w-4 h-4" />
            <span>Rename</span>
          </button>

          <flux:separator />

          <!-- Remove -->
          <button class="w-full px-3 py-2 text-left text-sm hover:bg-white/10 flex items-center space-x-2 text-red-400"
            x-on:click="$wire.removeSource($store.contextMenu.sourceId); $store.contextMenu.close()">
            <x-phosphor-trash class="w-4 h-4" />
            <span>Remove</span>
          </button>
        </div>
      </template>
    </div>
  </template>

</div>

<script @cspNonce>
  // document.addEventListener('DOMContentLoaded', function() {
  //   const userId = @json(Auth::id());
  //   const storeName = @json($storeName);

  //   Echo.private(`sources.${userId}`)
  //     .listen('.source.updated', (data) => {

  //       const sourceId = data.source?.id || data.id;

  //       //console.log('Source updated:', sourceId, 'Store:', storeName);    

  //       if (sourceId && Alpine.store(storeName)) {
  //         Increment count in the matching store
  //         Alpine.store(storeName).increment(sourceId);
  //       }

  //     });
  // });
</script>
