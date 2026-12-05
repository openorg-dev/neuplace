{{-- <flux:button icon="star" variant="ghost" wire:click="toggle" square size="sm"
  icon:variant="{{ $isFavorite ? 'solid' : 'outline' }}"/> --}}
  @dump($isFavorite)
  @dump('asd')
  <flux:button 
    icon="star" 
    :variant="$variant" 
    wire:click="toggle" 
    square 
    :size="$size"
    icon:variant="{{ $isFavorite ? 'solid' : 'outline' }}"
/>