@props([
    // Alpine expression: row is active when true.
    'active' => 'false',
    // Alpine click expression.
    'click' => '',
    // Inactive row variant (subtle: muted gray, white on hover).
    'variant' => 'nav',
    // Full-width row with left-aligned text.
    'block' => true,
    // Keep Flux button's default rounded-full shape (used for aside rows).
    'pill' => false,
    // Flux button size: base in sidebar, sm in horizontal floating bar.
    'size' => 'base',
    // Active indicator line: left | bottom | none.
    'marker' => 'left',
    // Active row variant: nav-current (sidebar), filled (floating bar), aside-current (aside).
    'activeVariant' => 'nav-current',
])

@php
  // Sidebar rows use rounded-lg; aside and floating bar keep Flux's default rounded-full.
  $layout = $block ? ($pill ? 'w-full justify-start!' : 'w-full justify-start! rounded-lg!') : '';
  $hasRowSlots = isset($leading) || isset($trailing);
@endphp

@if (isset($trailing))
<div class="group relative w-full">
@endif

<div class="group/navbtn contents" x-bind:data-active="({!! $active !!}) ? 'true' : null">
  <flux:button :size="$size" :variant="$activeVariant" {{ $attributes->class([$layout, 'not-group-data-[active]/navbtn:hidden group-data-[active]/navbtn:inline-flex']) }} x-on:click="{!! $click !!}" aria-current="page">
    @if ($marker === 'left')
      <span class="pointer-events-none absolute left-1.5 top-1/2 -translate-y-1/2 h-3.5 w-0.5 rounded-full bg-current" aria-hidden="true"></span>
    @elseif ($marker === 'bottom')
      <span class="pointer-events-none absolute bottom-1 left-1/2 -translate-x-1/2 h-0.5 w-4 rounded-full bg-current" aria-hidden="true"></span>
    @endif
    @if ($hasRowSlots)
      <span class="flex w-full min-w-0 items-center gap-2">
        @isset($leading)
          <span class="shrink-0 flex items-center">{{ $leading }}</span>
        @endisset
        <span class="flex-1 min-w-0 truncate text-left">{{ $slot }}</span>
      </span>
    @else
      {{ $slot }}
    @endif
  </flux:button>
  <flux:button :size="$size" :variant="$variant" {{ $attributes->class([$layout, 'group-data-[active]/navbtn:hidden']) }} x-on:click="{!! $click !!}">
    @if ($hasRowSlots)
      <span class="flex w-full min-w-0 items-center gap-2">
        @isset($leading)
          <span class="shrink-0 flex items-center">{{ $leading }}</span>
        @endisset
        <span class="flex-1 min-w-0 truncate text-left">{{ $slot }}</span>
      </span>
    @else
      {{ $slot }}
    @endif
  </flux:button>
</div>

@if (isset($trailing))
  <div class="absolute right-2 top-1/2 -translate-y-1/2 z-10 flex items-center">
    {{ $trailing }}
  </div>
</div>
@endif
