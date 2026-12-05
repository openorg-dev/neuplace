{{-- UI Update: Replaced speaker icon with eye/eye-slash --}}
<flux:button :icon="$isDisabled ? 'eye-slash' : 'eye'" :variant="$variant" wire:click.stop="toggleDisable" square
  :size="$size" icon:variant="{{ $isDisabled ? 'solid' : 'outline' }}" class="text-amber-500 dark:text-amber-300" />