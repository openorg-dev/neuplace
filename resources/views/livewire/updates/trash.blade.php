@php
  // UI Configuration (Local to View)
  $forceRead = false;
  $showAvatar = true;
  $showSenderName = true;
  $timestampField = 'deleted_at';
@endphp

<div>
  <x-updates.viewer-list context="trash" title="Trash" emptyMessage="Trash is empty." :permanent="true" :infiniteScrollEnabled="$infiniteScrollEnabled"
    :totalCount="$totalCount" :showTodaySection="$showTodaySection" :updates="$groupedUpdates" :viewMode="$viewMode" :forceRead="$forceRead" :showAvatar="$showAvatar"
    :showSenderName="$showSenderName" :timestampField="$timestampField" :collectionItemType="$collectionItemType">
    <x-slot:actions>
      <flux:modal.trigger name="confirm-empty-trash-{{ request('layerKey') }}">
        <flux:button variant="filled" size="sm" :disabled="($totalCount ?? 0) <= 0">
          Empty
        </flux:button>
      </flux:modal.trigger>
    </x-slot:actions>

    <!-- Modal must stay outside teleport -->
    <flux:modal name="confirm-empty-trash-{{ request('layerKey') }}" variant="filled" class="max-w-md">
      <div class="space-y-6">
        <div>
          <flux:heading size="lg">Empty Trash?</flux:heading>
          <flux:subheading>This will permanently delete all items in your trash. This action cannot be undone.
          </flux:subheading>
        </div>
        <div class="flex gap-2">
          <flux:modal.close>
            <flux:button variant="ghost">Cancel</flux:button>
          </flux:modal.close>
          <flux:button variant="danger" wire:click="emptyTrash"
            x-on:click="$flux.modal('confirm-empty-trash-{{ request('layerKey') }}').close()">
            Permanently Delete All
          </flux:button>
        </div>
      </div>
    </flux:modal>





  </x-updates.viewer-list>
</div>
