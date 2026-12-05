@php
  $isActive = $activeSourceId == $source->id;
@endphp

<div x-data="{
    count: { total: 0, read: 0, unread: 0 },
    get hasUnread() {
        return this.count.unread > 0;
      },
    get percentage() {
        return this.count.total > 0 ?
            (this.count.read / this.count.total) * 100 :
            0;
      }
    }" 
    x-init="const store = Alpine.store('listStores').get('sources');
    if (!store) return;

    // Safely read initial count
    count = { ...store.counts[{{ $source->id }}] } ?? { total: 0, read: 0, unread: 0 };
    "
  x-effect="
        const store = Alpine.store('listStores').get('sources');
        if (store) {
            count = { ...store.counts[{{ $source->id }}] } ?? { total: 0, read: 0, unread: 0 };
        }
    "
  wire:key="source-{{ $source->id }}-list-item"
  class="source-list-item {{ $isActive ? 'bg-zinc-600/10  rounded-md' : '' }}">

  <!-- Source Item -->
  <div wire:click="loadUnreadMessages('{{ $source->id }}')"
    class="group flex items-center justify-between hover:bg-zinc-600/5 py-4 px-4 rounded-md cursor-pointer transition-colors duration-200">


    <!-- Left Section: Avatar and Info -->
    <div class="flex items-center gap-4 flex-1 min-w-0">

      <!-- Avatar and Main Info -->
      <div class="flex items-center gap-6 min-w-[375px]">

        <!-- Avatar -->
        <x-avatar size="lg" :name="$source->source_name" :domain="$source->primary_domain" :imgUrl="$source->source_icon" wire:key="source-avatar-{{ $source->id }}" />

        <div class="flex flex-col min-w-0 flex-1">
          <flux:heading>
            {{ $source->source_name }}
          </flux:heading>

          <template x-if="hasUnread">
            <div class="flex gap-4 items-center flex-1 min-w-0 mt-2">

              <flux:text x-show="count.unread > 0"
                x-html="`${count.total} updates, <span class='text-green-600'>${count.unread} unread</span>`"
                class="text-xs text-zinc-500">
              </flux:text>


              <div class="flex flex-col items-end gap-2 w-full max-w-[100px] flex-1">
                <div class="w-full bg-green-600 rounded-xs h-0.5">
                  <div class="h-0.5 rounded-xs transition-all duration-300 ease-out bg-zinc-600"
                    :style="`width: ${percentage}%`">
                  </div>
                </div>
              </div>
            </div>
          </template>

          <template x-if="!hasUnread">
            <flux:text class="text-xs mt-2">
              No unread updates
            </flux:text>
          </template>          
        </div>
      </div>
    </div>

    <!-- Right Section: Actions -->
    <div class="flex items-center gap-8 ml-4">
      <flux:button.group>
        <flux:button size="xs" variant="ghost">Mute</flux:button>
        <flux:button size="xs" variant="ghost"><span class="text-red-400">Delete</span></flux:button>
      </flux:button.group>
      <livewire:favorite-toggle :source-id="$source->id" variant="ghost" size="sm" :wire:key="'favorite-'.$source->id" />
    </div>
  </div>

  <!-- Updates Section -->
  @if ($isActive)
    <div class="px-4 pb-4 rounded-b-md">
      <livewire:source-updates :source-id="$activeSourceId" :wire:key="'source-updates-'.$activeSourceId" />
    </div>
  @endif

  @if (!$isActive)
    <flux:separator variant="subtle" />
  @endif

</div>
