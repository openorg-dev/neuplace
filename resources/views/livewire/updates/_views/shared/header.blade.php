{{-- resources/views/livewire/updates/views/shared/header.blade.php --}}
@props(['title'])


<header class="mt-6 mb-6 px-6">
  <div class="flex justify-between items-center ">
    <div class="flex items-center gap-3">
      <x-phosphor-clock class="size-8" />
      <flux:heading size="lg">{{$title}}</flux:heading>
    </div>

    <div class="flex items-center gap-4">

      <x-filter-input model="search" placeholder="Filter..." :errors="$searchErrors" debounce="300" />

      <div class="flex gap-2">
        <flux:dropdown>
          <flux:button variant="filled" square>
            <x-phosphor-dots-three-outline class="size-4" />
          </flux:button>
          <flux:menu keep-open>
            <flux:menu.group heading="Filters">
              <livewire:unread-toggle />
              {{-- <livewire:sources.filters.show-muted-toggle wire:key="show-muted-toggle" /> --}}
            </flux:menu.group>
            <flux:navmenu.item href="#" variant="danger">
              <div class="flex items-center gap-4">
                <x-phosphor-trash-simple class="size-4 text-red-400" />
                <span>Delete all items</span>
              </div>
            </flux:navmenu.item>
          </flux:menu>
        </flux:dropdown>

        <flux:button variant="filled" square x-on:click="const tid = $store.toastCenter?.show({ message: 'Items deleted', style: 'success' }); $wire.deleteSelected('{{ $collectionItemType }}', true, tid)">
          <x-phosphor-trash-simple class="size-4 text-red-400" />
        </flux:button>
      </div>
    </div>
  </div>
</header>