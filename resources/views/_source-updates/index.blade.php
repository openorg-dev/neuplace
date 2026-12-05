<x-layouts.app>  
  <livewire:updates 
    :source="$source"
    {{-- :updates="$updates"  --}}
    {{-- :lastPage="$lastPage" --}}
    :key="'source-updates-' . $source->id"
  />
</x-layouts.app>