<x-ui.page>



  <x-ui.page.header title="Sources">
    <x-slot:primary>
      <x-ui.total-count :count="$totalCount" entity="source" />
    </x-slot:primary>

    {{-- Keep Add RSS in actions while the primary slot is hidden. --}}
    <x-slot:actions>
      <div class="flex items-center gap-1">
        <div class="flex items-center mr-2">
          <x-ui.total-count :count="$totalCount" entity="source" />
        </div>
        <flux:separator vertical class="my-1.5 mr-1" />
        <flux:modal.trigger name="add-rss-source">
          <flux:button variant="ghost" size="sm" square data-testid="add-source-btn" title="Add RSS" aria-label="Add RSS">
            <x-phosphor-plus class="size-5" />
          </flux:button>
        </flux:modal.trigger>
      </div>
    </x-slot:actions>
  </x-ui.page.header>

  <x-ui.page.sections>
    <div class="flex flex-col space-y-12">
      {{-- In a quiet week the strip is empty, but the topics must stay reachable. --}}
      @if (count($this->activeTags) >= 2 || $this->tagCount > 0)
        <x-updates.active-tags :tags="$this->activeTags" :total="$this->tagCount"
          :title="count($this->activeTags) > 0 ? 'Active this week' : 'Topics'" variant="cards" wire:key="sources-active-tags" />
      @endif

      <section>

        <x-ui.section-header title="Source list" />

        <x-ui.infinite-scroll :infinite-scroll-enabled="$infiniteScrollEnabled" type="sources">
          @if (count($sources))
            <div wire:key="sources-all-active-section">
              @include('livewire.sources.partials.group-section', [
                  // 'title' => 'All sources',
                  'items' => $sources,
                  'count' => $totalCount,
                  'isSpotlight' => false,
                  'showFilters' => true,
              ])
            </div>
          @else
            <div class="w-full flex flex-col opacity-60 mt-2">
              <x-ui.skeleton.list count="3" />
              
              <div class="flex justify-center mt-8 text-center px-4">
                <flux:text variant="subtle" class="font-mono">
                  {{ __('Your connected sources will appear here. Add a new source to get started.') }}
                </flux:text>
              </div>
            </div>
          @endif
        </x-ui.infinite-scroll>
      </section>
    </div>

  </x-ui.page.sections>


</x-ui.page>


<script @cspNonce>
  window.currentContext = 'sources';
  window.currentSourceId = null;
  window.currentSourceSlug = null;

  document.addEventListener('livewire:initialized', () => {
    Alpine.store('sourceState')?.initCounts(@js($initialCounts));
  });
</script>
