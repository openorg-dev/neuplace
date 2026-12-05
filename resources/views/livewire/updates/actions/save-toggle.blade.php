<flux:button :variant="$variant" :size="$size" square data-testid="save-toggle" {{-- icon="bookmark"
  :icon:variant="$isSaved ? 'solid' : 'outline'" --}} wire:click.stop="toggle">
  @if($isSaved)
    <x-phosphor-bookmark-simple-fill class="size-6 text-zinc-300" />
  @else
    <x-phosphor-bookmark-simple class="size-6 text-amber-500" />
  @endif
</flux:button>