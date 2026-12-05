<!-- Native Topbar (Single Instance, Store-Driven) -->
<div x-data="{
    get layer() { return $store.stackViewer.activeLayer || {} },
    get sourceId() { return this.layer?.sourceId || this.layer?.source?.id },
    get sourceState() { 
        if (!this.sourceId) return {};
        const state = $store.sourceState.sources[String(this.sourceId)];
        if (!state) { $store.sourceState.init(this.sourceId); return $store.sourceState.sources[String(this.sourceId)] || {}; }
        return state;
    },
    get resolvedSourceName() { return this.sourceState?.sourceName || this.layer?.source?.name || '' },
    get resolvedSourceDomain() { return this.sourceState?.sourceDomain || this.layer?.source?.domain || '' }
}"
  x-show="layer && layer.source && layer.type !== 'iframe'" x-cloak
  {{-- Matches pathbar enter/leave transition: top-down slide with fade. --}}
  x-transition:enter="transition ease-out duration-300 delay-[150ms]" x-transition:enter-start="opacity-0 -translate-y-4"
  x-transition:enter-end="opacity-100 translate-y-0" x-transition:leave="transition ease-in duration-200"
  x-transition:leave-start="opacity-100 translate-y-0" x-transition:leave-end="opacity-0 -translate-y-4"
  {{-- Hidden on wide screens for source list pages (actions live in page header); kept on iframe layers. --}}
  x-bind:class="layer.type === 'iframe' ? '' : 'lg:!hidden'"
  class="justify-start shrink min-w-0 lg:mr-4 max-lg:ml-auto max-lg:mt-16 items-center gap-4 flex">

    <template x-if="layer?.source">
      {{-- lg:-ml-2 offsets the bar's px-2 padding so the avatar aligns with the page edge. --}}
      <x-ui.floating-bar class="min-w-0 lg:-ml-2">
        
        <div class="flex items-center gap-2 min-w-0">
          <button 
            @click="layer.type === 'iframe' ? $store.stackViewer.push({ type: 'list', context: 'sources', title: resolvedSourceName || 'Source', icon: 'circle-stack', url: '/viewer/sources/' + (layer.source?.slug || layer.sourceSlug), sourceSlug: layer.source?.slug || layer.sourceSlug, source: layer.source }) : null" 
            :class="layer.type === 'iframe' ? 'cursor-pointer hover:opacity-80' : 'cursor-default'"
            class="flex items-center text-left transition-opacity focus:outline-none rounded-lg min-w-0">
            <x-sources.meta 
              name-expr="resolvedSourceName" 
              domain-expr="resolvedSourceDomain"
              avatar-url-expr="layer.source?.avatar_url" 
              id-expr="layer?.sourceId || layer?.source?.id"
              size="md" 
              avatar-size="sm"
              hideNameOnMobile="true"
            />
          </button>
        </div>

        <div class="flex items-center gap-1 shrink-0">
          <div class="flex items-center gap-1">
            <!-- 1. Favorite Toggle -->
            <flux:button @click="$store.stackViewer.toggleFavorite()" title="Favorite" variant="ghost" size="sm"
              square class="cursor-pointer">
              <x-phosphor-star-fill x-show="sourceState.isSourceFavorited" class="size-5 text-amber-500" />
              <x-phosphor-star-bold x-show="!sourceState.isSourceFavorited" class="size-5" />
            </flux:button>

            <!-- 2. Watchlist Toggle -->
            <flux:button @click="$store.stackViewer.toggleWatchlist()" title="Watchlist"
              variant="ghost" size="sm" square class="cursor-pointer">
              <x-phosphor-eye-fill x-show="sourceState.isSourceWatched" class="size-5 text-amber-500" />
              <x-phosphor-eye-bold x-show="!sourceState.isSourceWatched" class="size-5" />
            </flux:button>
            <!-- 4. Disable Toggle -->
            <flux:button @click="$store.stackViewer.toggleDisable()" title="Disable Source"
              variant="ghost" size="sm" square class="cursor-pointer">
              <x-phosphor-prohibit-fill x-show="sourceState.isSourceDisabled"
                class="size-5 text-red-500" />
              <x-phosphor-prohibit-bold x-show="!sourceState.isSourceDisabled" class="size-5" />
            </flux:button>
          </div>
        </div>
      </x-ui.floating-bar>
    </template>
</div>
