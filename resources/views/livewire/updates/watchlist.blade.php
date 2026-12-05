@php
  // UI Configuration (Local to View)
  $forceRead = true;
  $showAvatar = true;
  $showSenderName = true;
  $timestampField = 'sent_at';
@endphp

<div>
  <x-updates.viewer-list context="watchlist" title="Watchlist" emptyMessage="You have no updates from watched sources."
    :forceRead="$forceRead" :showAvatar="$showAvatar" :showSenderName="$showSenderName"
    :timestampField="$timestampField" :collectionItemType="$collectionItemType" :showTotalCount="false"
    :infiniteScrollEnabled="$infiniteScrollEnabled" :totalCount="$totalCount" :showTodaySection="$showTodaySection"
    :updates="$groupedUpdates" :viewMode="$viewMode" :showTitle="false">
    <x-slot:primary>
      <x-ui.count-indicator :count="$totalCount ?? 0" variant="count-only" suffix="watchlist" empty-message="No watched updates" />
    </x-slot:primary>
  </x-updates.viewer-list>
</div>
