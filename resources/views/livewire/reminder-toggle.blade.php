<flux:button
    variant="{{ $variant }}"
    size="{{ $size }}"
    square
    icon="bookmark"
    {{-- :icon:variant="$isReminderSet ? 'solid' : 'outline'" --}}
    wire:click="toggle"
/>
