@php

  $now = \Carbon\Carbon::now();

  $pinnedSources = $sources
    ->filter(fn($s) => (bool) $s->is_pinned)
    ->sortByDesc(fn($s) => $s->last_email_sent ?? $s->updated_at);

  $recentActiveSources = $sources
    ->filter(fn($s) => !(bool) $s->is_pinned && !(bool) $s->is_disabled)
    ->filter(fn($s) => $s->last_email_sent && \Carbon\Carbon::parse($s->last_email_sent) >= $now->copy()->subDay(1))
    ->sortByDesc(fn($s) => $s->last_email_sent ?? $s->updated_at);

  $hiddenActiveSources = $sources
    ->filter(fn($s) => !(bool) $s->is_pinned && !(bool) $s->is_disabled)
    ->filter(fn($s) => !$s->last_email_sent || \Carbon\Carbon::parse($s->last_email_sent) < $now->copy()->subDay(1))
    ->sortByDesc(fn($s) => $s->last_email_sent ?? $s->updated_at);

  $mutedSources = $sources
    ->filter(fn($s) => (bool) $s->is_disabled)
    ->sortByDesc(fn($s) => $s->last_email_sent ?? $s->updated_at);

  $initialCounts = $sources->mapWithKeys(fn($source) => [$source->id => (int) ($source->unread_count ?? 0)])->toArray();
@endphp

<div cloak x-data="{ selectedSource: null }" x-init="if (!$store.unreadCounts.isInitialized) {
    $store.unreadCounts.initStore({{ json_encode($initialCounts) }})
}" class="border-l border-zinc-400">

  {{-- Pinned Sources --}}
  @if ($pinnedSources->isNotEmpty())
    <div>
      @foreach ($pinnedSources as $source)
        @include('livewire.sources.item', ['source' => $source])
      @endforeach
    </div>
  @endif

  {{-- Recent Active Sources --}}
  @if ($recentActiveSources->isNotEmpty())
    {{-- <h3>Recent</h3> --}}
    <div>
      @foreach ($recentActiveSources as $source)
        @include('livewire.sources.item', ['source' => $source])
      @endforeach
    </div>
  @endif

  {{-- Hidden Active Sources --}}
  @if ($hiddenActiveSources->isNotEmpty())
    <div x-cloak class="mt-2">
      <div>
        <flux:navlist.item x-on:click="$store.unreadCounts.showHiddenActive = !$store.unreadCounts.showHiddenActive"
          icon="ellipsis-horizontal" badge="{{ $hiddenActiveSources->count() }}" badge:color="orange">
          Inactive for 24h+
        </flux:navlist.item>
        {{-- <div class="flex items-center mb-2 pl-3">
          <x-phosphor-dots-three class="size-6 mr-2 text-zinc-400" />
          <flux:text class="text-zinc-400 text-xs"><span class="text-blue-400 hidden">({{ $hiddenActiveSources->count()
              }})</span> </flux:text>
        </div> --}}



      </div>
      <div x-show="$store.unreadCounts.showHiddenActive" x-transition class="overflow-hidden">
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
  @endif


  {{-- <template x-teleport="body">
    <div x-cloak x-show="$store.contextMenu.isOpen"
      class="fixed z-500 bg-zinc-800 border border-zinc-700 rounded-md shadow-lg py-1 min-w-[120px] context-menu"
      x-bind:style="'left: ' + $store.contextMenu.position.x + 'px; top: ' + $store.contextMenu.position.y + 'px'"
      x-on:mouseleave="$store.contextMenu.close()" x-on:click.outside="$store.contextMenu.close()">

      <template x-if="$store.contextMenu.sourceId">
        <div>

          <!-- Favorite Toggle -->
          <livewire:favorite-toggle :source-id="$store . contextMenu . sourceId" :show-label="true" :compact="false" />

          <!-- Rename -->
          <button class="w-full px-3 py-2 text-left text-sm hover:bg-white/10 flex items-center space-x-2" x-on:click="$store.contextMenu.startEditing(
                        $store.contextMenu.sourceId, 
                        $store.contextMenu.sourceName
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
  </template> --}}

  <div x-data="{}" x-init="console.log('Alpine loaded:', Object.keys(Alpine.store))"></div>

  <template x-teleport="body">
    <div x-cloak x-show="$store.contextMenu.isOpen"
      class="fixed z-[500] bg-zinc-800 border border-zinc-700 rounded-md shadow-lg py-1 min-w-[120px] context-menu"
      x-bind:style="'left: ' + $store.contextMenu.position.x + 'px; top: ' + $store.contextMenu.position.y + 'px'"
      x-on:mouseleave="$store.contextMenu.close()" x-on:click.outside="$store.contextMenu.close()">

      <template x-if="$store.contextMenu.sourceId">
        <div>

          <!-- Favorite Toggle -->
          {{-- <livewire:favorite-toggle :source-id="$store.contextMenu.sourceId" :show-label="true" :compact="false" />
          --}}

          <button class="w-full px-3 py-2 text-left text-sm hover:bg-white/10 flex items-center space-x-2" {{--
            x-on:click="$wire.toggleFavorite($store.contextMenu.sourceId); $store.contextMenu.close()" --}} x-on:click="
              Livewire.dispatch('toggle-favorite', { sourceId: $store.contextMenu.sourceId });
              $store.contextMenu.close()
            ">
            <x-phosphor-heart class="w-4 h-4" />
            <span x-text="$store.contextMenu.isFavorite ? 'Unfavorite' : 'Favorite'"></span>
          </button>

          <!-- Rename -->
          <button class="w-full px-3 py-2 text-left text-sm hover:bg-white/10 flex items-center space-x-2"
            x-on:click="$store.contextMenu.startEditing($store.contextMenu.sourceId, $store.contextMenu.sourceName)">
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
  document.addEventListener('DOMContentLoaded', function () {
    const userId = @json(Auth::id());

    Echo.private(`sources.${userId}`)
      .listen('.source.updated', (data) => {
        console.log('Source updated event received:', data);

        const sourceId = data.source?.id || data.id;

        if (sourceId && Alpine.store('unreadCounts')) {
          Alpine.store('unreadCounts').increment(sourceId);

          setTimeout(() => {
            Livewire.dispatch('refresh-sources', {
              useCache: false
            });
          }, 500);

        }
      });
  });
</script>