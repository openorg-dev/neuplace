<flux:button :variant="$variant" wire:click.stop="toggleFavorite" square :size="$size" data-testid="favorite-toggle">
  @if($isFavorite)
    <x-phosphor-star-fill class="size-5 text-amber-300" />
  @else
    <x-phosphor-star class="size-5 text-zinc-300" />
  @endif
</flux:button>