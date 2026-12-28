@props([
    'title' => null,
    'description' => null,
    'type' => 'default', // default, danger, success, warning
    'hideActionOnMobile' => false,
    'hideTitleOnMobile' => false,
    'compact' => false,
    // Draw the inset divider even on the first child (a row that opens a bare card after another block).
    'divided' => false,
    // Unusable row: the title drops from strong to the normal tone; controls are disabled by the caller.
    'disabled' => false,
])

@php
    // Status tone goes through Flux's own colour prop.
    $tone = match($type) {
        'danger' => 'red',
        'success' => 'green',
        'warning' => 'amber',
        default => null,
    };

    // Stacked: title over description on the left, the control on the right. The inset hairline
    // above every row but the first comes from ::before, so it stops short of the card edges.
    $dividerClasses = $divided
        ? 'before:absolute before:top-0 before:inset-x-6 before:border-t before:border-white/10'
        : '[&:not(:first-child)]:before:absolute [&:not(:first-child)]:before:top-0 [&:not(:first-child)]:before:inset-x-6 [&:not(:first-child)]:before:border-t [&:not(:first-child)]:before:border-white/10';

    $containerClasses = 'relative flex flex-wrap items-center justify-between gap-x-6 gap-y-4 min-h-16 '
        . ($compact ? 'py-4' : 'px-6 py-4') . ' ' . $dividerClasses;

    $actionClasses = 'shrink-0 flex items-center justify-end gap-4 '
        . ($hideActionOnMobile ? 'hidden md:flex' : '');
@endphp

<div data-settings-row {{ $attributes->merge(['class' => $containerClasses]) }}>

  @if(isset($leading))
    <div class="shrink-0">
      {{ $leading }}
    </div>
  @endif

  <div class="min-w-0 flex-1 basis-60 flex flex-col gap-1">
    @if($title || isset($titleSuffix))
      <div class="flex items-center gap-2 flex-wrap">
        @if($title)
          <flux:text :variant="$disabled ? null : 'strong'" :color="$tone" class="font-medium {{ $hideTitleOnMobile ? 'hidden md:block' : '' }}">{{ $title }}</flux:text>
        @endif
        {{ $titleSuffix ?? '' }}
      </div>
    @endif

    @if($description)
      <flux:text variant="subtle" :color="$tone">{{ $description }}</flux:text>
    @endif
    {{ $descriptionSlot ?? '' }}
  </div>

  @if(isset($action))
    <div class="{{ $actionClasses }}">
      {{ $action }}
    </div>
  @endif

</div>
{{ $slot }}
