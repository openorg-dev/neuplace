@php $attributes = $unescapedForwardedAttributes ?? $attributes; @endphp

@props([
    'variant' => 'outline',
])

@php
  $classes = Flux::classes('shrink-0')->add(
      match ($variant) {
          'outline' => '[:where(&)]:size-6',
          'solid' => '[:where(&)]:size-6',
          'mini' => '[:where(&)]:size-5',
          'micro' => '[:where(&)]:size-4',
      },
  );
@endphp

{{-- Your SVG code here: --}}



<svg {{ $attributes->class($classes) }} data-flux-icon aria-hidden="true">
  <path
    d="M181.66,133.66l-80,80a8,8,0,0,1-11.32-11.32L164.69,128,90.34,53.66a8,8,0,0,1,11.32-11.32l80,80A8,8,0,0,1,181.66,133.66Z">
  </path>
</svg>

