@props([
    // Topic key; icon resolved via TaggingVocabulary::tagIcon.
    'topic',
    // Size: sm (aside row) | md (next to avatar stack) | lg (topic header, default).
    'size' => 'lg',
])

@php
  $iconComponent = app(\App\Services\Tagging\TaggingVocabulary::class)->tagIcon($topic);
  $frameSize = match ($size) {
      'sm' => 'size-8',
      'aside' => 'size-9 lg:size-8',
      // md: matches source-faces md avatar stack size.
      'md' => 'size-10',
      default => 'size-10 md:size-12',
  };
  $iconSize = match ($size) {
      'sm' => 'size-4',
      'aside' => 'size-5 lg:size-4',
      'md' => 'size-5',
      default => 'size-6',
  };
@endphp

<div {{ $attributes->class("flex items-center justify-center rounded-full border border-white/10 shadow-lg bg-zinc-800 shrink-0 {$frameSize}") }}>
  {{-- data-topic-icon: rendered SVG does not preserve the icon name; read by tests. --}}
  <x-dynamic-component :component="$iconComponent" data-topic-icon="{{ Str::after($iconComponent, 'phosphor-') }}"
    aria-hidden="true" class="{{ $iconSize }} text-zinc-300" />
</div>
