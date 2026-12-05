{{-- resources/views/livewire/updates/views/list/item.blade.php --}}
@props(['update', 'collectionItemType'])

<div wire:key="saved-{{ $update->id }}-list-item" 
     class="group flex items-center justify-between py-3 px-4 transition-colors border-b border-gray-200 dark:border-gray-700 hover:bg-gray-50 dark:hover:bg-gray-800">

    <div class="flex items-center gap-3 flex-1">
        <!-- Checkbox -->
        <flux:checkbox 
            wire:model="selectedItems"
            value="{{ $update->id }}"
        />
        
        <!-- Content -->
        <div class="flex-1 min-w-0">
            <div class="flex items-center gap-2 mb-1">
                <span class="font-medium text-gray-900 dark:text-white truncate">
                    {{ $update->source->source_name ?? 'Unknown Source' }}
                </span>
                <span class="text-xs text-gray-500">•</span>
                <span class="text-sm text-gray-500 truncate">
                    {{ $update->subject }}
                </span>
            </div>
            <p class="text-sm text-gray-500 truncate">
                {{ $update->sender_name }} • {{ $update->sent_at->diffForHumans() }}
            </p>
        </div>
    </div>

    <!-- Actions -->
    <div class="flex items-center gap-2 opacity-0 group-hover:opacity-100 transition-opacity">
        <flux:button 
            wire:click="selectListItem({{ $update->id }})"
            variant="ghost"
            size="sm"
            icon="eye"
            title="View email"
        />
    </div>
</div>