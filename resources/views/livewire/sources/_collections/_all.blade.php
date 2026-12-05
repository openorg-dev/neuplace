<div
  x-data 
  x-init="$store.listStores.getOrInit('sources', @js($initialCounts))"
>
  <!-- Error Display -->
  @if ($hasError)
    <div class="bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded mb-4 flex justify-between items-center">
      <div>
        <strong>Error:</strong> {{ $errorMessage }}
      </div>
      <button wire:click="reload" class="bg-red-600 text-white px-3 py-1 rounded text-sm hover:bg-red-700">
        Retry
      </button>
    </div>
  @endif

  <header>
    <div class="flex justify-between items-center px-6 py-4">
      <div class="flex items-center gap-3">
        <x-phosphor-database class="size-6 text-zinc-200" />
        <flux:heading size="lg">My Sources</flux:heading>
      </div>
    </div>
  </header>

  <flux:separator />

  <div class="px-6 mt-8 flex justify-between items-center ">

    <flux:heading size="sm" class="text-zinc-200"></flux:heading>

    <flux:button.group>
    <flux:button wire:click="toggleView" variant="filled" icon="bars-3" size=sm/>    
      <flux:button 
        icon="chevron-down" 
        wire:click="reload" 
        variant="filled" 
        title="Reload"
        size=sm
        :loading="$isLoading && $page === 1"
      />
    </flux:button.group>
  </div>

  <div class="px-6 mt-6">    
    
    <x-ui.infinite-scroll :infinite-scroll-enabled="$infiniteScrollEnabled">
      @if($sources->isNotEmpty())
        <div class="">
          @foreach($sources as $source)
            @include('livewire.sources.partials.item', ['source' => $source])
          @endforeach
        </div>
      @else
        <p class="text-sm text-stone-400 text-center py-8">No sources found</p>
      @endif
    </x-ui.infinite-scroll>
  </div>
</div>
