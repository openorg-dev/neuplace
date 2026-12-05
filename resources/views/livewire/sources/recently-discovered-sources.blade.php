<div wire:init="loadData" class="w-full">
  @if(!$readyToLoad)
    {{-- 🌌 Discovery Skeleton --}}
    <div class="mb-6">
      <div class="h-8 w-64 bg-white/5 rounded-lg animate-pulse"></div>
    </div>
    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-2 xl:grid-cols-4 gap-6 mt-6">
      @foreach(range(1, 4) as $i)
        <div class="h-[96px] bg-white/5 rounded-2xl border border-white/5 animate-pulse"></div>
      @endforeach
    </div>
  @elseif(count($sources) > 0)
    {{-- 🌌 Discovery Header --}}
    <div class="mb-6">

      <div class="flex items-end gap-3">
        <x-phosphor-sparkle-fill class="size-5 text-indigo-400 hidden" />
        <div class="flex items-center gap-3">
          <x-ui.section-header title="Recently Discovered" margin-bottom="mb-0" class="text-blue-300" />
          <flux:text variant="subtle">Newly integrated channels
          </flux:text>
        </div>
      </div>
    </div>

    {{-- 🌌 Discovery Grid --}}
    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-2 xl:grid-cols-4 gap-6 mb-12">
      @foreach($sources as $spotlight)
        @include('livewire.sources.partials.source-spotlight-card', [
          'spotlight' => $spotlight,
          'index' => $loop->index
        ])
      @endforeach
            </div>
  @endif
</div>
