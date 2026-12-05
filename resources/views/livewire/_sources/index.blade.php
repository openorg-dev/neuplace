{{-- <div x-data x-init="if (!$store.sourcesCountStore?.isInitialized) {
    $store.sourcesCountStore?.init(@js($initialCounts));
} else {
    $store.sourcesCountStore?.updateCounts(@js($initialCounts));
}">

  <flux:navlist.item icon="circle-stack">Sources</flux:navlist.item>

  <div class="ml-5 border-l border-zinc-700/50">
    @include('livewire.sources.list', [
      'sources' => $sources, 
      'storeName' => 'sourcesCountStore',
      'context' => $this->sourceType,
      ])
  </div>

</div> --}}

<div 
  x-data 
  x-init="
    if (!$store.listStores.get('sources')) {
      $store.listStores.init('sources', @js($initialCounts));
    } else {
      $store.listStores.get('sources').updateCounts(@js($initialCounts));
    }
  ">
  <flux:navlist.item icon="circle-stack">
    Sources
  </flux:navlist.item>

  <div class="ml-5 border-l border-zinc-700/50">
    @include('livewire.sources.list', [
      'sources' => $sources, 
      'storeName' => 'sources',
      'context' => $this->sourceType,
    ])
  </div>
</div>

