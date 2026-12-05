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

  {{-- @dump($searchErrors) --}}

  <header class="mt-6 mb-6 px-6">
    <div class="flex justify-between items-center ">
      <div class="flex items-center gap-3">
        <x-phosphor-clock class="size-8" />
        <flux:heading size="lg">Saved</flux:heading>
      </div>

      <div class="flex items-center gap-4">

        <x-filter-input 
            model="search"
            placeholder="Filter..."
            :errors="$searchErrors"
            debounce="300"
        />

      </div>
    </div>
  </header>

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
                  'timestampField' => 'read_at',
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
                  'timestampField' => 'read_at',
              ])
            @elseif ($viewMode === 'grid')
              @include('livewire.updates.grid.index', ['updates' => $olderUpdates])
            @endif
          </div>
        @endif

        <!-- No updates message -->
        @if ($todayUpdates->isEmpty() && $olderUpdates->isEmpty())
          <flux:text color="red" class="text-center py-8">No updates found</flux:text>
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
