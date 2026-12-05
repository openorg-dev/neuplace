{{-- resources/views/livewire/updates/views/shared/empty-state.blade.php --}}
<div class="text-center py-12">
    <x-phosphor-bookmark-simple class="size-12 mx-auto text-gray-400 dark:text-gray-600 mb-4" />
    <p class="text-gray-500 dark:text-gray-400">No saved updates found</p>
    @if($search)
        <p class="text-sm text-gray-400 dark:text-gray-500 mt-1">Try changing your search terms</p>
    @endif
</div>