@props(['count' => 0, 'visible' => 0])

@if($visible > 0 || $count > 0)
  <flux:badge color="amber" size="sm" class="animate-pulse">
    <x-phosphor-lightning-fill class="size-3 mr-1.5 inline-block" />
    <flux:text>{{ $visible }} Spiking</flux:text>
    @if($count > 0)
      <span class="mx-1 opacity-50">·</span>
      <span class="font-medium">+{{ $count }} more</span>
    @endif
  </flux:badge>
@endif