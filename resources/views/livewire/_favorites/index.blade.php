{{-- <div x-data x-init="if (!$store.favoriteCountStore.isInitialized) {
    $store.favoriteCountStore.init(@js($favoriteInitialCounts));
} else {
    $store.favoriteCountStore.updateCounts(@js($favoriteInitialCounts));
}">
  <flux:navlist.item icon="star" class="mb-2">
    Favorites
  </flux:navlist.item>

  <div class="ml-5 border-l border-zinc-700/50" >
    @include('livewire.sources.list', [
      'sources' => $favorites, 
      'storeName' => 'favoriteCountStore',
      'context' => $this->sourceType,
      ])
  </div>
</div> --}}

<div x-data 
  x-init="
    if (!$store.listStores.get('favorites')) {
      $store.listStores.init('favorites', @js($favoriteInitialCounts));
    } else {
      $store.listStores.get('favorites').updateCounts(@js($favoriteInitialCounts));
    }
  ">
  <flux:navlist.item icon="star" class="mb-2">
    Favorites
  </flux:navlist.item>  

  <div class="ml-5 border-l border-zinc-700/50">
    @include('livewire.sources.list', [
      'sources' => $favorites, 
      'storeName' => 'favorites',
      'context' => $this->sourceType,
    ])
  </div>
</div>



