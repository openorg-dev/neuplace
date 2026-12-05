@props([
    'active' => 'false',
    'click' => '',
    'variant' => 'aside',
    'activeVariant' => 'aside-current',
])

<x-ui.nav-button
  :variant="$variant"
  :active-variant="$activeVariant"
  marker="none"
  :pill="true"
  :active="$active"
  :click="$click"
  {{ $attributes->class('max-lg:h-12 max-lg:px-4') }}
>
  @isset($leading)
    <x-slot:leading>{{ $leading }}</x-slot:leading>
  @endisset

  {{ $slot }}

  @isset($trailing)
    <x-slot:trailing>{{ $trailing }}</x-slot:trailing>
  @endisset
</x-ui.nav-button>
