<div>
  @if (count($updates))
  <div class="flex flex-col" wire:key="updates-list-container-{{ $section }}">
      @php 
        $shownOlderHeader = false; 
        $hasSeenToday = false;
        $tsField = $timestampField ?? 'sent_at';
      @endphp

      @foreach ($updates as $update)
        @php 
            $uKey = ($update['type'] ?? '') === 'burst' ? $update['id'] : $update['id']; 
            
            // 🧠 Unified Header Logic: Inject "Older" divider when crossing today's boundary
            $sentAt = data_get($update, 'type') === 'burst' 
                ? data_get($update, 'latest_timestamp') 
                : data_get($update, $tsField);
                
            $isToday = $sentAt ? \Carbon\Carbon::parse($sentAt)->timezone(auth()->user()->timezone ?? 'UTC')->isToday() : false;
            
            if ($isToday) {
                $hasSeenToday = true;
            }
        @endphp

        @if (!$isToday && $hasSeenToday && !$shownOlderHeader && !($hideOlderHeader ?? false))
            <x-ui.section-header title="Older activity" wire:key="older-header-separator" class="mt-16" />
            @php $shownOlderHeader = true; @endphp
        @endif

        {{-- loadMore and live inserts mark rows with is_new; the class is kept so morph does not reset and replay the animation. --}}
        <div wire:key="item-wrapper-{{ $uKey }}" @class(['infinite-row-enter' => $update['is_new'] ?? false])>
          @if (($update['type'] ?? '') === 'burst')
            @include('livewire.updates.partials.burst-group', [
              'burst' => $update,
              'forceRead' => $forceRead ?? false,
              'showAvatar' => $showAvatar ?? true,
              'showSenderName' => $showSenderName ?? true,
              'previewLastUpdate' => true,
              'collectionItemType' => $collectionItemType ?? 'updates',
            ])
          @else
            @include('livewire.updates.list.item', [
              'update' => $update,
              'rowSwipe' => true,
              'forceRead' => $forceRead ?? false,
              'showAvatar' => $showAvatar ?? true,
              'showSenderName' => $showSenderName ?? true,
              'collectionItemType' => $collectionItemType ?? 'updates',
            ])
          @endif
        </div>
      @endforeach
    </div>
  @else
    <div class="flex flex-col items-center justify-center py-12 text-zinc-500">
      <x-phosphor-smiley-blank class="size-12 mb-4 opacity-20" />
      <flux:heading size="lg">No recent updates</flux:heading>
    </div>
  @endif
</div>
