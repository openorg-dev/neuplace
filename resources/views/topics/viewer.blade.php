<x-layouts.viewer>
  <livewire:topics.topic-list :topic="$topic" :initialDeepLinkId="$selectedId ?? null"
    :wire:key="'topic-list-'.$topic" />
</x-layouts.viewer>
