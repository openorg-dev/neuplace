@php
  // UI Configuration (Local to View)
  $forceRead = true;
  $showAvatar = true;
  $showSenderName = true;
  $timestampField = 'sent_at';
@endphp

<div>
  <x-updates.viewer-list context="unread" title="Unread" emptyMessage="Hooray! No unread updates." :forceRead="$forceRead"
    :showAvatar="$showAvatar" :showSenderName="$showSenderName" :timestampField="$timestampField" :collectionItemType="$collectionItemType" showTotalCount="true" :infiniteScrollEnabled="$infiniteScrollEnabled"
    :totalCount="$totalCount" :showTodaySection="$showTodaySection" :updates="$groupedUpdates" :viewMode="$viewMode">

    <x-slot:actions>
      <div class="flex items-center gap-1">
        <flux:text variant="subtle" class="tabular-nums">
          <span x-text="$store.sourceState.totalUnread">{{ (int) ($totalCount ?? 0) }}</span> unread
        </flux:text>
        @php $weeklyDelta = $unreadWeeklyDelta ?? null; @endphp
        @if ($weeklyDelta !== null && $weeklyDelta !== 0)
          <span class="ml-1 inline-flex" title="{{ abs($weeklyDelta) }} {{ $weeklyDelta < 0 ? 'fewer' : 'more' }} than last week">
            @if ($weeklyDelta < 0)
              <x-phosphor-trend-down class="size-4 text-red-400" />
            @else
              <x-phosphor-trend-up class="size-4 text-emerald-400" />
            @endif
          </span>
        @endif
      </div>
    </x-slot:actions>

    {{-- <x-slot:mastheadExtra>
      <div class="w-full flex items-center gap-6 hidden">
        <div class="flex items-center gap-2">          
          <flux:badge color="blue" variant="solid" size="sm">{{ number_format($totalCount) }}</flux:badge>
        </div>
        <div class="flex items-center gap-2">
          <flux:button variant="filled" wire:click="markAllAsRead" wire:loading.attr="disabled"
            class="bg-teal-500/10 hover:bg-teal-500/20 text-teal-500 border-teal-500/20">
            <div class="flex items-center gap-2">
              <span>Mark all as read</span>
            </div>
          </flux:button>
        </div>
      </div>
    </x-slot:mastheadExtra> --}}
    {{-- <x-slot:primary>
      <x-ui.count-indicator :count="$unreadCount ?? 0" variant="count-only" suffix="unread updates" reactive />
    </x-slot:primary> --}}

  </x-updates.viewer-list>
</div>
