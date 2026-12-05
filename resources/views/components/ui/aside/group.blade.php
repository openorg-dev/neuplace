@props([
    'heading' => null,
    'icon' => null,
    'sub' => false,
])

{{-- On desktop, rows in a headed group are indented under the heading; on mobile or unheaded groups, the pill background bleeds left so content aligns with the heading. --}}
<div class="w-full flex flex-col items-start gap-2">
  @if ($heading)
    <x-ui.aside.heading :icon="$icon" :sub="$sub">{{ $heading }}</x-ui.aside.heading>
  @endif

  <div @class([
      'flex flex-col items-start gap-2',
      '-ml-4 w-[calc(100%+1rem)]' => ! $heading,
      'w-full max-lg:-ml-4 max-lg:w-[calc(100%+1rem)]' => $heading,
  ])>
    {{ $slot }}
  </div>
</div>
