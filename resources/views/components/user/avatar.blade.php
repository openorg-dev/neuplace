@props([
    // Tailwind size class: size-6, size-8 ...
    'size' => 'size-8',
])

@php $user = auth()->user(); @endphp

@if ($user?->avatar)
  <div x-data="{ failed: false }" {{ $attributes->merge(['class' => "{$size} rounded-full relative shrink-0"]) }}>
    <img x-show="!failed" src="{{ $user->avatar }}" x-on:error="failed = true" referrerpolicy="no-referrer" alt="{{ $user->name }}" class="{{ $size }} rounded-full object-cover shadow-sm">
    <div x-show="failed" x-cloak class="{{ $size }} flex items-center justify-center rounded-full text-zinc-400">
      <x-phosphor-user class="size-5" />
    </div>
  </div>
@else
  <div {{ $attributes->merge(['class' => "{$size} flex items-center justify-center rounded-full text-zinc-400 shrink-0"]) }}>
    <x-phosphor-user class="size-5" />
  </div>
@endif
