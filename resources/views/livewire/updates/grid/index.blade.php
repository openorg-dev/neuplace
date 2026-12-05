<div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
  @forelse ($updates as $email)
    @include('livewire.updates.grid.item', ['email' => $email])
  @empty
    <p class="text-sm text-stone-400 col-span-full">No recent update</p>
  @endforelse
</div>
