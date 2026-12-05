<div class="relative w-full">



  {{-- Metrics Overview--}}
  <div class="mt-6">
    <livewire:metrics.dashboard-metrics />
  </div> 


  {{-- Dashboard Content --}}
  <div class="mt-12">
 
    <x-sources.spotlight :sources="$spotlightSources" />

    {{-- Main Sources Explorer --}}
    <div class="mt-8">
      {{-- Segment Navigation --}}
      <div class="flex items-center gap-2 overflow-x-auto no-scrollbar mb-4">
        @foreach(($segments ?? []) as $key => $data)
          <flux:text wire:click="setSegment('{{ $key }}')"
            class="flex items-center gap-2 p-4 border-b-2 cursor-pointer {{ ($activeSegment ?? '') === $key ? 'text-zinc-400  border-zinc-400' : 'border-zinc-600' }}">
            <x-dynamic-component :component="$data['icon'] ?? 'phosphor-stack'"
              class="size-4 transition-transform group-hover:scale-110 {{ ($activeSegment ?? '') === $key ? 'text-blue-400' : ($data['color'] ?? 'text-zinc-600') }}" />
            {{ $data['label'] ?? $key }}
            <span
              class="ml-2 px-2 py-1 {{ ($activeSegment ?? '') === $key ? 'bg-zinc-800 text-zinc-400' : 'bg-zinc-800 text-zinc-400' }}">
              {{ $segmentCounts[$key] ?? 0 }}
            </span>
          </flux:text>
        @endforeach
      </div>

      {{-- Loading State --}}
      <div wire:loading wire:target="setSegment, loadMore, search" class="w-full">
        <div class="space-y-4">
          @for($i = 0; $i < 8; $i++)
            <div class="h-16 bg-zinc-800/40 rounded-xl animate-pulse border border-white/5"></div>
          @endfor
        </div>
      </div>

      {{-- Source Table --}}
      <div wire:loading.remove wire:target="setSegment, loadMore, search">
        @if (!empty($segmentedSources[$activeSegment]))
                <x-ui.infinite-scroll :infinite-scroll-enabled="$infiniteScrollEnabled">
                  <div class="w-full">
                    {{-- Table Header --}}
                    <div class="hidden lg:grid grid-cols-[0.5fr_2fr_1fr_1.25fr_1.25fr_1fr_1fr] gap-4 py-3 bg-zinc-800/40 px-4 mb-2 items-center">
                      <div></div>
                      <div>
                        <flux:heading >Source</flux:heading>
                      </div>
                      <div class="">
                        <flux:heading>Updates</flux:heading>
                      </div>
                      <div>
                        <flux:heading>Engagement</flux:heading>
                      </div>
                      <div class="text-center">
                        <flux:heading>Performance</flux:heading>
                      </div>
                      <div class="text-center">
                        <flux:heading>Status</flux:heading>
                      </div>
                      <div class="text-right pr-6">
                        <flux:heading>Timing</flux:heading>
                      </div>
                    </div>

                    {{-- Table Body --}}
                    <div class="">
                      @foreach ($segmentedSources[$activeSegment] as $i => $source)
                        @include('livewire.sources.partials.source-row', [
                          'source' => $source,
                          'index' => $i,
                          'segments' => $segments,
                          'activeSegment' => $activeSegment
                        ])
                      @endforeach
                      </div>
                </div>
          </x-ui.infinite-scroll>

         @else
                <div class="py-20 text-center bg-zinc-800/20 rounded-2xl border border-dashed border-white/10">

                                <div class="flex flex-col items-center max-w-sm mx-auto">
                      <div class="size-16 rounded-full bg-zinc-800 flex items-center justify-center mb-4">
                      <x-dynamic-component :component="$segments[$activeSegment]['icon'] ?? 'phosphor-stack'" class="size-8 text-zinc-600" />
                      </div>
                  <flux:heading size="lg">No {{ strtolower($segments[$activeSegment]['label'] ?? 'matching') }} sources</flux:heading>
                      <flux:text variant="subtle" class="mt-2 mb-6 text-center">
                            @if($activeSegment === 'disabled')
                              You haven't muted any sources yet. Muted sources won't show up in your main feed.
                            @else
                                  Looks like you don't have any active sources in this category.
                                @endif
                                    </flux:text>
                                  </div>
                                </div>
              @endif
        </div>
    </div>
</div>
    <script @cspNonce>
        window.currentContext = 'sources';
        window.currentSourceId = null;
        window.currentSourceSlug = null;

        document.addEventListener('livewire:initialized', () => {
                Alpine.store('sourceState')?.initCounts(@js($initialCounts));
        });
    </script>
</div>