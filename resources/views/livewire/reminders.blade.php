<div>
  <!-- Error Display -->
  @if ($hasError)
    <div class="bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded mb-4 flex justify-between items-center">
      <div>
        <strong>Error:</strong> {{ $errorMessage }}
      </div>
      <button wire:click="reload" class="bg-red-600 text-white px-3 py-1 rounded text-sm hover:bg-red-700">
        Retry
      </button>
    </div>
  @endif

  <header class="px-6 py-6">
    <div class="flex justify-between items-center">
      <div class="flex items-center gap-3">
        {{-- <x-phosphor-bookmark-simple class="size-8" /> --}}
        <x-phosphor-bookmark-simple class="size-8" />
        <flux:heading size="lg">Saved</flux:heading>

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
              <flux:navmenu.item href="#" icon="trash" variant="danger">Delete items</flux:navmenu.item>
            </flux:menu>
          </flux:dropdown>
          <flux:button variant="filled" square x-on:click="const tid = $store.toastCenter?.show({ message: 'Items deleted', style: 'success' }); $wire.deleteSelected('{{ $collectionItemType }}', true, tid)">
            <x-phosphor-trash-simple class="size-4 text-red-400" />
          </flux:button>
        </div>
      </div>
    </div>
  </header>




  {{-- <div class="p-6 mt-12">
    <!-- Infinite Scroll Container -->
    <x-ui.infinite-scroll infinite-scroll-enabled="$infiniteScrollEnabled">
      @if ($viewMode === 'list')
        @include('livewire.updates.list.index', [
            'forceRead' => false,
            'showAvatar' => true,
            'showSenderName' => true,
            'timestampField' => 'created_at',
        ])
      @elseif ($viewMode === 'grid')
        @include('livewire.updates.grid.index')
      @endif
    </x-ui.infinite-scroll>
  </div> --}}

  {{-- <div class="px-6 mt-12">
    <!-- Infinite Scroll Container -->
    <x-ui.infinite-scroll>
      @if ($showTodaySection)
        <!-- Today Section -->
        @if ($todayUpdates->isNotEmpty())
          <div class="mb-8">
            <flux:heading size="lg" class="mb-4">
              {{ $todaySectionTitle }}
            </flux:heading>
            @if ($viewMode === 'list')
              @include('livewire.updates.list.index', [
                  'updates' => $todayUpdates,
                  'collectionItemType' => $collectionItemType,
                  'forceRead' => false,
                  'showAvatar' => true,
                  'showSenderName' => true,
                  'timestampField' => 'reminder_created_at',
              ])
            @elseif ($viewMode === 'grid')
              @include('livewire.updates.grid.index', ['updates' => $todayUpdates])
            @endif
          </div>
        @endif

        <!-- Older Section -->
        @if ($olderUpdates->isNotEmpty())
          <div>
            <flux:heading size="lg" class="mb-4">
              Recent
            </flux:heading>
            @if ($viewMode === 'list')
              @include('livewire.updates.list.index', [
                  'updates' => $olderUpdates,
                  'collectionItemType' => $collectionItemType,
                  'forceRead' => false,
                  'showAvatar' => true,
                  'showSenderName' => true,
                  'timestampField' => 'reminder_created_at',
              ])
            @elseif ($viewMode === 'grid')
              @include('livewire.updates.grid.index', ['updates' => $olderUpdates])
            @endif
          </div>
        @endif

        <!-- No updates message -->
        @if ($todayUpdates->isEmpty() && $olderUpdates->isEmpty())
          <div class="flex items-center gap-2 justify-center mt-16">
            <x-phosphor-smiley-x-eyes class="size-8"/>
            <flux:text>No saved items</flux:text>
          </div>
        @endif
      @else
        <!-- Orijinal display (Today section olmadan) -->
        @if ($viewMode === 'list')
          @include('livewire.updates.list.index', [
              'forceRead' => false,
              'showAvatar' => true,
              'showSenderName' => true,
              'timestampField' => 'created_at',
          ])
        @elseif ($viewMode === 'grid')
          @include('livewire.updates.grid.index')
        @endif
      @endif
    </x-ui.infinite-scroll>
  </div> --}}

  <div class="px-6 mt-12">
    <!-- Infinite Scroll Container -->
    <x-ui.infinite-scroll>
      @if ($showTodaySection)
        <!-- Today Section -->
        @if ($todayUpdates->isNotEmpty())
          <div class="mb-8">
            <flux:heading size="lg" class="mb-4">
              {{ $todaySectionTitle }}
            </flux:heading>
            @if ($viewMode === 'list')
              @include('livewire.updates.list.index', [
                  'updates' => $todayUpdates,
                  'collectionItemType' => $collectionItemType,
                  'forceRead' => false,
                  'showAvatar' => true,
                  'showSenderName' => true,
                  'timestampField' => 'reminder_created_at',
              ])
            @elseif ($viewMode === 'grid')
              @include('livewire.updates.grid.index', ['updates' => $todayUpdates])
            @endif
          </div>
        @endif

        <!-- Older Section -->
        @if ($olderUpdates->isNotEmpty())
          <div>
            <flux:heading size="lg" class="mb-4">
              Recent
            </flux:heading>
            @if ($viewMode === 'list')
              @include('livewire.updates.list.index', [
                  'updates' => $olderUpdates,
                  'collectionItemType' => $collectionItemType,
                  'forceRead' => false,
                  'showAvatar' => true,
                  'showSenderName' => true,
                  'timestampField' => 'reminder_created_at',
              ])
            @elseif ($viewMode === 'grid')
              @include('livewire.updates.grid.index', ['updates' => $olderUpdates])
            @endif
          </div>
        @endif

        <!-- No updates message -->
        @if ($todayUpdates->isEmpty() && $olderUpdates->isEmpty())
          <div class="flex items-center gap-2 justify-center mt-16">
            <x-phosphor-smiley-x-eyes class="size-8" />
            <flux:text>No saved items</flux:text>
          </div>
        @endif
      @else
        <!-- Orijinal display (Today section olmadan) -->
        @if ($viewMode === 'list')
          @include('livewire.updates.list.index', [
              'forceRead' => false,
              'showAvatar' => true,
              'showSenderName' => true,
              'timestampField' => 'created_at',
          ])
        @elseif ($viewMode === 'grid')
          @include('livewire.updates.grid.index')
        @endif
      @endif
    </x-ui.infinite-scroll>
  </div>

  @include('livewire.updates.viewer')
</div>
