@props([
    'variant' => 'list', 
    'isPrimary' => false, 
    'padding' => null,
    'density' => 'default',
    'hoverable' => true
])

@php
  // density: mobile breathing room; desktop is uniform (px-4 py-4). Explicit padding always wins.
  $padding = $padding ?? match ($density) {
      'comfortable' => 'px-5 py-5 md:px-4 md:py-4',
      'spacious' => 'px-6 py-6 md:px-4 md:py-4',
      default => 'px-4 py-4',
  };

  // Fallback if variant="primary" was used
  if ($variant === 'primary') {
      $isPrimary = true;
      $variant = 'list';
  }

  $bgClasses = '';
  
  if ($variant === 'outline') {
      // Border only, no fill: for placeholder rows such as an empty section.
      $bgClasses = 'border border-dotted border-white/10' . ($hoverable ? ' hover:border-white/20' : '');
  } elseif ($variant === 'nested') {
      // A row inside a grouped card (burst): a card on mobile, a plain row on desktop.
      $bgClasses = 'bg-white/5 md:bg-transparent' . ($hoverable ? ' hover:bg-white/10 md:hover:bg-white/5' : '');
  } elseif ($variant === 'light') {
      $bgClasses = 'bg-zinc-800/50' . ($hoverable ? ' hover:bg-zinc-700/50' : '');
  } elseif ($isPrimary) {
      $bgClasses = 'bg-blue-400/15' . ($hoverable ? ' hover:bg-blue-400/25' : '');
  } else {
      $bgClasses = 'bg-white/5' . ($hoverable ? ' hover:bg-white/10' : '');
  }
@endphp

<div {{ $attributes->merge(['class' => "group relative {$padding} rounded-2xl transition-all duration-300 flex flex-col justify-center overflow-hidden touch-pan-y {$bgClasses}"]) }}>
  {{ $slot }}
</div>
