{{-- resources/views/livewire/updates/pages/saved.blade.php --}}
<div>

  @include('livewire.updates.views.shared.header', [
      'title' => 'Saved Updates'
  ])


  <!-- Error State -->
  @if ($hasError)
    <div class="bg-red-50 dark:bg-red-900/20 border border-red-200 dark:border-red-800 rounded-lg p-4 mb-6">
      <div class="flex items-center gap-3">
        <x-phosphor-warning class="size-5 text-red-500" />
        <div>
          <p class="text-red-800 dark:text-red-200 font-medium">{{ $errorMessage }}</p>
          <button wire:click="reload"
            class="text-red-600 dark:text-red-400 hover:text-red-800 dark:hover:text-red-200 text-sm mt-1">
            Try again
          </button>
        </div>
      </div>
    </div>
  @endif

  <!-- Infinite Scroll Container -->
  <div class="px-6 mt-12">
    <x-ui.infinite-scroll :infinite-scroll-enabled="$this->infiniteScrollEnabled">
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
          @include('livewire.updates.views.shared.empty-state')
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
