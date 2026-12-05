@php
  // UI Configuration (Local to View)
  $forceRead = true;
  $showAvatar = true;
  $showSenderName = true;
  $timestampField = 'sent_at';
@endphp

<div>
  <x-updates.viewer-list context="favorites" title="Favorites" emptyMessage="You have no updates from favorite sources."
    :forceRead="$forceRead" :showAvatar="$showAvatar" :showSenderName="$showSenderName"
    :timestampField="$timestampField" :collectionItemType="$collectionItemType" :showTotalCount="false"
    :infiniteScrollEnabled="$infiniteScrollEnabled" :totalCount="$totalCount" :showTodaySection="$showTodaySection"
    :updates="$groupedUpdates" :viewMode="$viewMode" :showTitle="false">
    <x-slot:primary>
      <x-ui.count-indicator :count="$totalCount ?? 0" variant="count-only" suffix="favorites" empty-message="No favorite updates" />
    </x-slot:primary>
  </x-updates.viewer-list>
</div>