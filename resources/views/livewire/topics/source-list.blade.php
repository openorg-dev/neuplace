{{-- Syncs with the active topic page. $wire.topic is reactive state, so a change on either side re-runs the effect; the latest topic wins. --}}
<div class="w-full" x-data
  x-effect="const t = $store.stackViewer.activeTopic; if (t && t !== $wire.topic) $wire.setTopic(t)">
  {{-- Keyed by topic: a full list of topic A followed by a full list of topic B must still report again. --}}
  <div class="hidden" wire:key="{{ $keyPrefix }}topic-state-{{ $topic }}-{{ count($sources) > 0 ? 'full' : 'empty' }}"
    x-init="$dispatch('aside-widget-has-items', { key: 'topic', topic: {{ Js::from($topic) }}, hasItems: {{ count($sources) > 0 ? 'true' : 'false' }} })"></div>

  @if (count($sources) > 0)
    @include('livewire.sources._favorite-list', [
        'sources' => $sources,
        'storeName' => $this->sourceType,
        'context' => $this->sourceType,
        'keyPrefix' => $keyPrefix,
    ])
  @endif
</div>
