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
