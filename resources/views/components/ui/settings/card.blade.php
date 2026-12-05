@props([
    'type' => 'default', // default, danger, success, warning
    'bare' => false,
])

@php
    $isOnboarding = $type === 'onboarding' && !$bare;

    if ($bare) {
        $classes = 'divide-y divide-white/5';
    } else {
        $baseClasses = 'rounded-2xl divide-y shadow-sm overflow-hidden ';

        $typeClasses = match($type) {
            'danger' => 'bg-red-900/10 border border-red-900/50 divide-red-900/50',
            'success' => 'bg-emerald-900/10 border border-emerald-900/50 divide-emerald-900/50',
            'warning' => 'bg-amber-900/10 border border-amber-900/50 divide-amber-900/50',
            'onboarding' => 'bg-zinc-900 border border-white/10 divide-white/10',
            default => 'bg-white/5 divide-white/10',
        };

        $classes = $baseClasses . $typeClasses;
    }

    $headerClasses = $isOnboarding
        ? 'px-4 py-4 md:px-6 md:py-6 flex flex-col gap-2 bg-white/[0.03]'
        : 'px-4 py-4 md:px-6 flex flex-col gap-2';

    $footerClasses = $isOnboarding
        ? 'px-4 py-4 md:px-6 bg-white/[0.03]'
        : 'px-4 py-4 md:px-6';
@endphp

<div {{ $attributes->merge(['class' => $classes]) }}>
  @if (isset($header) || isset($description))
    <div class="{{ $headerClasses }}">
      @if (isset($header))
        <flux:heading :size="$isOnboarding ? 'lg' : 'base'">{{ $header }}</flux:heading>
      @endif
      @if (isset($description))
        <flux:text variant="subtle">{{ $description }}</flux:text>
      @endif
    </div>
  @endif

  {{ $slot }}

  @if (isset($footer))
    <div class="{{ $footerClasses }}">
      {{ $footer }}
    </div>
  @endif
</div>
