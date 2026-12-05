<x-layouts.viewer>
  <livewire:sources.viewer-list :source="$source" :sourceId="$source['id']" :initialDeepLinkId="$selectedId ?? null"
    :wire:key="'viewer-list-'.$source['id']" />
</x-layouts.viewer>