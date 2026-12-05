<x-layouts.updates.layout heading="{{ $source->name }}"  icon={{$source->icon_url}}>
  <div x-data x-init="$watch('$store.emailViewer.open', value => {
      if (!value) {
          queueMicrotask(() => Livewire.dispatch('closeEmail'))
      }
  })">   
    
    <!-- Email Listesi -->
    @include('livewire.updates.list')

    
    <!-- Email Viewer -->
    @include('livewire.updates.viewer')

  </div>
</x-layouts.updates.layout>