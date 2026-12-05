@php
  // UI Configuration (Local to View)
  $forceRead = true;
  $showAvatar = true;
  $showSenderName = true;
  $timestampField = 'saved_at';
@endphp

<div>
  <x-updates.viewer-list context="saved" title="Saved" emptyMessage="No saved updates yet." :forceRead="$forceRead"
    :showAvatar="$showAvatar" :showSenderName="$showSenderName" :timestampField="$timestampField" :collectionItemType="$collectionItemType" :infiniteScrollEnabled="$infiniteScrollEnabled" :totalCount="$totalCount"
    :showTodaySection="$showTodaySection" :updates="$groupedUpdates" :viewMode="$viewMode">

    {{-- Clear is in the actions slot because the primary slot is hidden. --}}
    <x-slot:actions>
      <flux:modal.trigger name="confirm-clear-saved-{{ request('layerKey') }}">
        <flux:button variant="filled" size="sm" :disabled="($totalCount ?? 0) <= 0">
          Clear
        </flux:button>
      </flux:modal.trigger>
    </x-slot:actions>

    <flux:modal name="confirm-clear-saved-{{ request('layerKey') }}" variant="filled" class="max-w-md">
      <div class="space-y-6">
        <div>
          <flux:heading size="lg">Clear saved items?</flux:heading>
          <flux:subheading>This will move all your saved items to the trash.</flux:subheading>
        </div>
        <div class="flex gap-2">
          <flux:modal.close>
            <flux:button variant="ghost">Cancel</flux:button>
          </flux:modal.close>
          <flux:button variant="danger" wire:click="clearSaved"
            x-on:click="$flux.modal('confirm-clear-saved-{{ request('layerKey') }}').close()">
            Clear List
          </flux:button>
        </div>
      </div>
    </flux:modal>

  </x-updates.viewer-list>


</div>
