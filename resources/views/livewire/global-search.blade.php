<x-ui.page>




  <x-ui.page.sections>
    <section class="mt-4">
      <div x-data="{
          searchQuery: @entangle('query'),
          context: @entangle('from'),
          sourceName: @js($sourceName),
          suggestedScopes: [
              { id: 'channels', title: 'Sources' },
              { id: 'updates', title: 'Updates', icon: 'bolt' },
              { id: 'saved', title: 'Saved', icon: 'bookmark' },
              { id: 'recently-read', title: 'Recently Read', icon: 'clock' },
              { id: 'trash', title: 'Trash', icon: 'trash' }
          ],
      
          init() {
              // Include the current source in suggested scopes when inside a source
              if (this.sourceName) {
                  this.suggestedScopes.unshift({
                      id: 'sources',
                      title: this.sourceName,
                      icon: 'rss'
                  });
              }
      
              // Notify parent and update Livewire when query changes
              this.$watch('searchQuery', (value) => {
                  let q = (value || '').toString().trim();
      
                  if (window.parent && window.parent !== window) {
                      window.parent.postMessage({
                          type: 'search-query-updated',
                          query: q
                      }, window.location.origin);
                  } else if (window.Alpine && window.Alpine.store('stackViewer')) {
                      // Native Mode: Update store directly without message overhead
                      const activeLayer = window.Alpine.store('stackViewer').activeLayer;
                      if (activeLayer && activeLayer.context === 'search') {
                          activeLayer.query = q;
                      }
                  }
      
                  clearTimeout(this.searchTimeout);
      
                  this.searchTimeout = setTimeout(() => {
                      $wire.set('query', q);
                  }, 300);
              });
      
              // Refresh search when context (scope) changes
              this.$watch('context', (value) => {
                  if (window.parent && window.parent !== window) {
                      window.parent.postMessage({
                          type: 'search-context-updated',
                          from: value
                      }, window.location.origin);
                  } else if (window.Alpine && window.Alpine.store('stackViewer')) {
                      const activeLayer = window.Alpine.store('stackViewer').activeLayer;
                      if (activeLayer && activeLayer.context === 'search') {
                          activeLayer.from = value;
                      }
                  }
      
                  clearTimeout(this.searchTimeout);
                  this.searchTimeout = setTimeout(() => {
                      $wire.set('from', value);
                  }, 150);
              });
      
              // Focus
              setTimeout(() => this.$el.querySelector('input')?.focus(), 150);
          },
      
          toggleScope(scopeId) {
              if (this.context === scopeId) {
                  this.context = '';
              } else {
                  this.context = scopeId;
              }
          },
      
          searchTimeout: null,
      
          get activeScope() {
              return (this.suggestedScopes || []).find(s => s.id === this.context);
          }
      }" class="relative">



        <div class="relative group/input-container search-input-container">
          <flux:input x-model="searchQuery" @input="searchQuery = $event.target.value" icon="magnifying-glass"
            x-bind:placeholder="activeScope ? 'Search in ' + activeScope.title + '...' : 'Search...'"
            clearable class="w-full transition-all duration-300">
            <x-slot:iconTrailing>
              <span class="pointer-events-none" x-text="$store.shortcuts.keyFor('search', false)">⌘K</span>
            </x-slot:iconTrailing>
          </flux:input>
        </div>

        {{-- Scope Pills Toggles --}}
        <div
          class="-mx-4 md:mx-0 mt-4 [mask-image:linear-gradient(to_right,transparent,black_1rem,black_calc(100%-3rem),transparent)] md:[mask-image:none]"
          x-show="suggestedScopes.length > 0" x-cloak>
          <div
            class="flex flex-nowrap md:flex-wrap items-center gap-2 overflow-x-auto md:overflow-x-visible no-scrollbar px-4 md:px-0 pb-1 md:pb-0">
            <template x-for="scope in suggestedScopes" :key="scope.id">
              <button @click="toggleScope(scope.id)"
                class="flex items-center px-4 py-1.5 rounded-full text-xs font-medium transition-colors border shrink-0"
                :class="context === scope.id ?
                    'bg-indigo-500/15 text-indigo-400 border-indigo-500/30 shadow-sm' :
                    'bg-zinc-800/50 text-zinc-400 border-zinc-700/50 hover:text-zinc-300 hover:bg-zinc-800 hover:border-zinc-600'">
                <span x-text="scope.title" class="pointer-events-none tracking-wide"></span>
              </button>
            </template>
            <!-- Extra spacer to ensure the last pill isn't completely faded at the end of scroll -->
            <div class="shrink-0 w-4 md:hidden"></div>
          </div>
        </div>

        <!-- Error Message -->
        @if ($errors->has('query'))
          <flux:error>{{ $errors->first('query') }}</flux:error>
        @endif

        {{-- Stable Status & Loading Row --}}
        <div class="mt-4 h-6 relative flex items-center justify-between overflow-hidden px-1">
          <div class="flex items-center gap-2">
            <flux:text x-cloak variant="subtle" class="text-xs italic transition-all duration-200"
              x-text=" (searchQuery || '').trim().length > 0 && (searchQuery || '').trim().length < 3 
                     ? 'Please enter at least 3 characters...' 
                     : 'Search powered by Typesense' "
              x-bind:class="(searchQuery || '').trim().length > 0 && (searchQuery || '').trim().length < 3 ? 'text-indigo-400/90' :
                  'text-zinc-500'">
            </flux:text>

            <div wire:loading.delay wire:target="query, from">
              <x-phosphor-circle-notch-bold class="size-5 text-indigo-400 animate-spin" />
            </div>
          </div>
        </div>
      </div>

      <!-- Results -->
      @if (strlen($query) >= 3 && !$errors->has('query') && count($sources) === 0 && count($updates) === 0)
        <flux:text wire:loading.remove class="mt-4">
          No results found for "<span class="font-bold">{{ $query }}</span>"
        </flux:text>
      @endif

    </section>


    <section wire:loading.remove wire:target="query, from" class="">

      <!-- 1. SOURCES -->
      @if (count($sources) > 0)
        <div class="mb-16">
          <flux:heading class="mb-4" size="xl">Sources</flux:heading>
          <div class="space-y-2">
            @php $batchPayloads = \App\Services\Viewer\SourcePayloadBuilder::buildBatch(collect($sources)->pluck('id')->map(fn ($id) => (int) $id)->all()); @endphp
            @foreach ($sources as $source)
              @php
                  $basePayload = $batchPayloads[(int) $source['id']] ?? null;
                  $stackPayload = $basePayload
                      ? array_merge($basePayload, ['context' => 'sources'])
                      : \App\Services\Viewer\SourcePayloadBuilder::build(
                          (int) $source['id'],
                          ['context' => 'sources']
                      );
                  $clickAction = "Livewire.dispatch('ui.stack.push', " . \Illuminate\Support\Js::from($stackPayload) . ")";
              @endphp
              @include('livewire.sources.list.item', [
                  'source' => $source,
                  'onClick' => $clickAction,
              ])
            @endforeach

            @if(empty($from) && $totalSourcesCount > 10)
              <div class="pt-2 flex justify-center">
                <button wire:click="$set('from', 'channels')" class="text-xs text-blue-500 hover:text-blue-400 font-medium transition-colors px-3 py-1.5 rounded-full bg-blue-500/10 hover:bg-blue-500/20">
                  + {{ $totalSourcesCount - 10 }} more sources found. Click to see all
                </button>
              </div>
            @endif
          </div>
        </div>
      @endif

      <!-- 2. UPDATES -->
      @if (count($updates) > 0)
        <div class="mb-8">
          <div class="flex items-center gap-2 mb-4">
            @if ($this->totalUpdatesCount > 0)
              <flux:heading variant="subtle" size="xl" class="">Found {{ $this->totalUpdatesCount }}
                {{ \Illuminate\Support\Str::plural($this->resultsTitle, $this->totalUpdatesCount) }}
              </flux:heading>
            @endif
          </div>

          <div class="space-y-2">
            @foreach ($updates as $index => $update)
              @include('livewire.updates.list.item', [
                  'update' => $update,
                  'showAvatar' => true,
                  'showSenderName' => true,
                  'collectionItemType' => 'search',
                  'showPlay' => false,
                  'timestampField' => 'sent_at'
              ])
            @endforeach
          </div>

          <!-- INFINITE SCROLL TRIGGER -->
          @if ($hasMoreUpdates)
            <div x-intersect.full="$wire.loadMore()" class="p-4 flex justify-center items-center mt-4">
              <div wire:loading wire:target="loadMore" class="flex items-center gap-2 text-zinc-500 text-sm">
                <x-phosphor-circle-notch-bold class="size-5 animate-spin" />
              </div>
            </div>
          @endif
        </div>
      @endif

    </section>
  </x-ui.page.sections>
</x-ui.page>
