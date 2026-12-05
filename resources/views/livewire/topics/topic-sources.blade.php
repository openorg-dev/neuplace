<x-ui.page>

  <x-ui.page.header :title="$topicLabel">
    <x-slot:prefix>
      <x-topics.avatar :topic="$topic" />
    </x-slot:prefix>
    <x-slot:primary>
      <x-ui.total-count :count="$totalCount" entity="source" />
    </x-slot:primary>
  </x-ui.page.header>

  <x-ui.page.sections>
    <section>
      <x-ui.infinite-scroll :infinite-scroll-enabled="$infiniteScrollEnabled" type="sources">
        @if (count($sources))
          <div wire:key="topic-sources-{{ $topic }}">
            @include('livewire.sources.partials.group-section', [
                'items' => $sources,
                'count' => $totalCount,
                'isSpotlight' => false,
                'showFilters' => false,
                'hideTags' => true,
            ])
          </div>
        @else
          <div class="flex justify-center mt-8 text-center px-4">
            <flux:text variant="subtle" class="font-mono">
              {{ __('None of the sources you follow carry this tag.') }}
            </flux:text>
          </div>
        @endif
      </x-ui.infinite-scroll>
    </section>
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
