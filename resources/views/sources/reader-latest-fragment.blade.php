<x-layouts.viewer>
  @if ($authorized)
    <livewire:sources.reader-latest :source-id="$source->id" :current-update-id="$currentId" />
    <livewire:sources.reader-topic :source-id="$source->id" :current-update-id="$currentId" />
  @endif
</x-layouts.viewer>
