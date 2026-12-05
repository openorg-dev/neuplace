<flux:button 
    :variant="$variant"
    wire:click.stop="toggle"
    square
    :size="$size"
    icon:variant="{{ $isPinned ? 'solid' : 'outline' }}"
>

@if($isPinned)
<x-phosphor-push-pin-fill class="size-5 text-zinc-200" />
@else
<x-phosphor-push-pin class="size-5 text-zinc-200" />
@endif
</flux:button>
