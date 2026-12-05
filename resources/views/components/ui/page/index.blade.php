@props([
    'variant' => 'default', // default, overlay
])

@php
  $variantClasses = match ($variant) {
      // Keep top spacing aligned with other overlay layers.
      'overlay' => 'px-6 md:px-8 space-y-8 mt-32',
      default => 'px-4 md:px-8 space-y-16 mt-32',
  };
@endphp

<div {{ $attributes->merge(['class' => "w-full max-w-5xl mx-auto flex flex-col {$variantClasses}"]) }}>
  {{$slot}}
</div>
