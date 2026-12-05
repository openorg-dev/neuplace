@props([
    'title' => null,
    'description' => null,
    'type' => 'default', // default, danger, success, warning
    'hideActionOnMobile' => false,
    'hideTitleOnMobile' => false,
    'compact' => false,
])

@php
    $titleClasses = match($type) {
        'danger' => 'text-red-400',
        'success' => 'text-emerald-400',
        'warning' => 'text-amber-400',
        default => '',
    };
    
    $descriptionClasses = match($type) {
        'danger' => 'text-red-400/80',
        'success' => 'text-emerald-400/80',
        'warning' => 'text-amber-400/80',
        default => '',
    };

    $containerClasses = 'grid grid-cols-[1fr_auto] justify-between transition-colors group ' . 
        ($compact ? 'py-4 min-h-[4rem] gap-x-4 gap-y-2' : 'px-4 py-4 md:flex md:flex-row md:items-center md:px-5 md:py-4 min-h-[4rem] gap-x-4 gap-y-2 md:gap-4 lg:gap-6');

    $titleColClasses = 'col-start-1 col-end-2 flex items-center gap-4 shrink-0 ' . 
        ($compact ? '' : 'md:w-64');

    $descColClasses = 'col-start-1 col-end-3 min-w-0 ' . 
        ($compact ? '' : 'md:col-auto md:flex-1');

    $actionColClasses = 'col-start-2 col-end-3 row-start-1 w-full shrink-0 flex items-center justify-end gap-4 ' . 
        ($compact ? '' : 'md:col-auto md:row-auto md:w-auto') . ' ' . 
        ($hideActionOnMobile ? ($compact ? 'hidden' : 'hidden md:flex') : '');
@endphp

<div {{ $attributes->merge(['class' => $containerClasses]) }}>
  
  <div class="{{ $titleColClasses }}">
    @if(isset($leading))
      <div class="shrink-0">
        {{ $leading }}
      </div>
    @endif
    <div class="flex items-center gap-2 flex-wrap">
      @if($title)
        <div class="{{ $hideTitleOnMobile && !$compact ? 'hidden md:block' : '' }}">
          <flux:heading class="{{ $titleClasses }}">{{ $title }}</flux:heading>
        </div>
      @endif
      {{ $titleSuffix ?? '' }}
    </div>
  </div>
  
  <div class="{{ $descColClasses }}">
    @if($description)
      <flux:text variant="subtle" class="{{ $descriptionClasses }}">{{ $description }}</flux:text>
    @endif
    {{ $descriptionSlot ?? '' }}
  </div>

  @if(isset($action))
    <div class="{{ $actionColClasses }}">
      {{ $action }}
    </div>
  @endif
  
</div>
{{ $slot }}
