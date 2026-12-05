@php
  // UI Configuration (Local to View)
  $forceRead = false;
  $showAvatar = true;
  $showSenderName = true;
  $timestampField = 'engaged_at';
@endphp

<div>
  <x-updates.viewer-list context="recently-read" title="Recent" emptyMessage="No recently read updates."
    :forceRead="false" :showAvatar="true" :showSenderName="true" :timestampField="'engaged_at'" :collectionItemType="$collectionItemType" :hasHeaderActions="false"
    :infiniteScrollEnabled="$infiniteScrollEnabled" :totalCount="$totalCount" :showTodaySection="$showTodaySection" :updates="$groupedUpdates" :viewMode="$viewMode">

    <x-slot:primary>
      <div class="flex items-center gap-4">
        {{-- <x-ui.count-indicator :count="$totalCount ?? 0" variant="count-only" suffix="recently read" empty-message="No recent updates" /> --}}
        <flux:modal.trigger name="confirm-clear-recent-{{ request('layerKey') }}">
          <flux:button variant="filled" class="!rounded-full" :disabled="($totalCount ?? 0) <= 0">
            Clear
          </flux:button>
        </flux:modal.trigger>
      </div>
    </x-slot:primary>

    <flux:modal name="confirm-clear-recent-{{ request('layerKey') }}" variant="filled" class="max-w-md">
      <div class="space-y-6">
        <div>
          <flux:heading size="lg">Clear your reading history?</flux:heading>
          <flux:subheading>This will remove all recently read items.</flux:subheading>
        </div>
        <div class="flex gap-2">
          <flux:modal.close>
            <flux:button variant="ghost">Cancel</flux:button>
          </flux:modal.close>
          <flux:button variant="danger" wire:click="clearRecent"
            x-on:click="$flux.modal('confirm-clear-recent-{{ request('layerKey') }}').close()">
            Clear List
          </flux:button>
        </div>
      </div>
    </flux:modal>

  </x-updates.viewer-list>
</div>
