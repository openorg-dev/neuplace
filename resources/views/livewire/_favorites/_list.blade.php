<div>
  @forelse ($favorites as $source)
    @include('livewire.sources.item', [
        'source' => $source,
        'storeName' => 'favoriteCountStore',
    ])
  @empty
    <div>No favorites yet.</div>
  @endforelse
</div>
