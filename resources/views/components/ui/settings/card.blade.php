@props([
    'type' => 'default', // default, danger, success, warning
    'bare' => false,
])

@php
    $isOnboarding = $type === 'onboarding' && ! $bare;

    // One opaque surface: no shadow, no translucency, no borders. Status is a tone change.
    if ($bare) {
        $classes = '';
    } else {
        $typeClasses = match($type) {
            'danger' => 'bg-red-950',
            'success' => 'bg-emerald-950',
            'warning' => 'bg-amber-950',
            default => 'bg-neutral-900',
        };

        $classes = 'rounded-[20px] py-2 overflow-hidden ' . $typeClasses;
    }

    $headerClasses = 'px-6 py-4 flex flex-col gap-2';
    $footerClasses = 'px-6 py-4';
@endphp

<div data-settings-card {{ $attributes->merge(['class' => $classes]) }}>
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
