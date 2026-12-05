{{-- Renders nothing when empty; notifies the aside shell of its state. --}}
<div class="w-full">
  <div class="hidden" wire:key="{{ $keyPrefix }}recent-state-{{ count($sources) > 0 ? 'full' : 'empty' }}"
    x-init="$dispatch('aside-widget-has-items', { key: 'recent', hasItems: {{ count($sources) > 0 ? 'true' : 'false' }} })"></div>

  @if (count($sources) > 0)
    @php $batchPayloads = \App\Services\Viewer\SourcePayloadBuilder::buildBatch(collect($sources)->pluck('id')->map(fn ($id) => (int) $id)->all()); @endphp
    <x-ui.aside.group>
      @foreach ($sources as $source)
        <div class="w-full" wire:key="{{ $keyPrefix }}recent-{{ $source['id'] }}">
          @include('livewire.sources._favorite-item', [
              'source' => $source,
              'storeName' => 'recent',
              'context' => $this->sourceType,
              'keyPrefix' => $keyPrefix . 'recent',
              'requireFavorite' => false,
              'stackPayload' => $batchPayloads[(int) $source['id']] ?? null,
          ])
        </div>
      @endforeach
    </x-ui.aside.group>
  @endif
</div>
