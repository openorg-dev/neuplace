<div>
  <header class="mt-6 mb-6 px-6">
    <div class="flex justify-between items-center">

      {{-- Source meta is now in array format --}}
      {{-- <x-sources.meta :source="$source" editable="true" />       --}}
   
      <div class="flex items-center">
        <div class="flex items-center gap-4">
          <x-filter-input model="search" placeholder="Filter..." :errors="$searchErrors" debounce="300" />

          <div class="flex gap-2">
     
            {{-- Favorite toggle --}} 
            <livewire:sources.actions.favorite-toggle :sourceId="$source['id']" :isFavorite="$userSettings['is_favorite'] ? true : false"/>

            {{-- More actions dropdown --}}
            <flux:dropdown>
              <flux:button variant="filled" square>
                <x-phosphor-dots-three-outline class="size-4" />
              </flux:button>

              <flux:menu keep-open>
                <flux:menu.group heading="Filters">
                  <livewire:unread-toggle />
                </flux:menu.group>

                <flux:navmenu.item href="#" icon="trash" variant="danger">
                  Delete items
                </flux:navmenu.item>
              </flux:menu>
            </flux:dropdown>

            {{-- Bulk delete --}}
            <flux:button 
              variant="filled" 
              square 
              x-on:click="const tid = $store.toastCenter?.show({ message: 'Items deleted', style: 'success' }); $wire.deleteSelected('{{ $collectionItemType }}', true, tid)"
            >
              <x-phosphor-trash-simple class="size-4 text-red-400" />
            </flux:button>

          </div>
        </div>
      </div>

    </div>
  </header>




  <div class="px-6 mt-12">

    <!-- Infinite Scroll Container -->
    <x-ui.infinite-scroll :infinite-scroll-enabled="$infiniteScrollEnabled">

      @if ($showTodaySection)

        {{-- --- TODAY SECTION --- --}}
        @if (!empty($todayUpdates))
          <div class="mb-8">
            <flux:heading size="lg" class="mb-4">
              {{ $todaySectionTitle }}
            </flux:heading>

            @if ($viewMode === 'list')
              @include('livewire.updates.list.index', [
                  'updates' => $todayUpdates,
                  'updateCollectionType' => '',
                  'forceRead' => true,
                  'showAvatar' => false,
                  'showSenderName' => false,
                  'timestampField' => 'sent_at',
              ])
            @elseif ($viewMode === 'grid')
              @include('livewire.updates.grid.index', ['updates' => $todayUpdates])
            @endif
          </div>
        @endif


        {{-- --- OLDER SECTION --- --}}
        @if (!empty($olderUpdates))
          <div>
            <flux:heading size="lg" class="mb-4">Recent</flux:heading>

            @if ($viewMode === 'list')
              @include('livewire.updates.list.index', [
                  'updates' => $olderUpdates,
                  'forceRead' => true,
                  'showAvatar' => false,
                  'showSenderName' => false,
                  'timestampField' => 'sent_at',
              ])
            @elseif ($viewMode === 'grid')
              @include('livewire.updates.grid.index', ['updates' => $olderUpdates])
            @endif
          </div>
        @endif


        {{-- No updates at all --}}
        @if (empty($todayUpdates) && empty($olderUpdates))
          <flux:heading>No recent update</flux:heading>
        @endif


      @else
        {{-- ---- NO TODAY SECTION MODE ---- --}}
        @if ($viewMode === 'list')
          @include('livewire.updates.list.index', [
              'forceRead' => true,
              'showAvatar' => true,
              'showSenderName' => true,
              'timestampField' => 'sent_at',
          ])
        @elseif ($viewMode === 'grid')
          @include('livewire.updates.grid.index')
        @endif
      @endif

    </x-ui.infinite-scroll>
  </div>

  @include('livewire.updates.viewer')
</div>
