@props([
    'count' => 0,
    'total' => 0,
    'variant' => 'default', // 'default', 'count-only' or 'pill'
    'prefix' => null,
    'suffix' => null,
    'emptyMessage' => 'Waiting for updates...',
    'reactive' => false,
    // Alpine expression: when provided, count is read reactively via x-text.
    'countExpr' => null,
])

@php
    // Preserve backward compatibility: default variant uses "Unread" prefix unless explicitly overridden
    if (!array_key_exists('prefix', $attributes->getAttributes())) {
        $prefix = $variant === 'default' ? 'Unread' : null;
    }
@endphp

{{-- pill: count inside a blue Flux badge (e.g. sidebar unread count). --}}
@if ($variant === 'pill')
  @if ($countExpr)
    <flux:badge size="sm" color="blue" x-text="{{ $countExpr }}">{{ $count }}</flux:badge>
  @else
    <flux:badge size="sm" color="blue">{{ $count }}</flux:badge>
  @endif
@elseif($reactive)
  <div class="flex items-baseline" x-data="{ 
      get reactiveCount() { return $store.sourceState.getTotalUnread(); },
      get reactiveTotal() { return $store.sourceState.getTotalCount(); },
      get displayCount() { return this.reactiveCount > 0 ? this.reactiveCount : {{ (int) $count }}; },
      get displayTotal() { return this.reactiveTotal > 0 ? this.reactiveTotal : {{ (int) $total }}; }
  }">
    @if ($variant === 'count-only')
      <flux:text x-show="displayCount > 0" x-cloak>
        @if($prefix)<span class="mr-1">{{ $prefix }}</span>@endif
        <span class="text-blue-400" x-text="displayCount">{{ $count }}</span>
        @if($suffix)<span class="ml-1">{{ $suffix }}</span>@endif
      </flux:text>
      @if($emptyMessage)
        <flux:text variant="subtle" class="text-sm" x-show="displayCount === 0" x-cloak>
          <span>{{ $emptyMessage }}</span>
        </flux:text>
      @else
        <flux:text x-show="displayCount === 0" x-cloak>
          @if($prefix)<span class="mr-1">{{ $prefix }}</span>@endif
          <span class="text-blue-400" x-text="displayCount">{{ $count }}</span>
          @if($suffix)<span class="ml-1">{{ $suffix }}</span>@endif
        </flux:text>
      @endif
    @else
      <flux:text x-show="displayTotal > 0" x-cloak>
        @if($prefix)<span class="mr-1">{{ $prefix }}</span>@endif
        <span class="text-blue-400" x-text="displayCount">{{ $count }}</span>
        <span class="mx-0.5">/</span>
        <span x-text="displayTotal">{{ $total }}</span>
        @if($suffix)<span class="ml-1">{{ $suffix }}</span>@endif
      </flux:text>
      @if($emptyMessage)
        <flux:text variant="subtle" class="text-sm" x-show="displayTotal === 0" x-cloak>
          <span>{{ $emptyMessage }}</span>
        </flux:text>
      @else
        <flux:text x-show="displayTotal === 0" x-cloak>
          @if($prefix)<span class="mr-1">{{ $prefix }}</span>@endif
          <span class="text-blue-400" x-text="displayCount">{{ $count }}</span>
          <span class="mx-0.5">/</span>
          <span x-text="displayTotal">{{ $total }}</span>
          @if($suffix)<span class="ml-1">{{ $suffix }}</span>@endif
        </flux:text>
      @endif
    @endif
  </div>
@else
  <div class="flex items-baseline">
    @if ($variant === 'count-only')
      @if($count > 0 || !$emptyMessage)
        <flux:text>
          @if($prefix)<span class="mr-1">{{ $prefix }}</span>@endif
          <span class="text-blue-400" @if($countExpr) x-text="{{ $countExpr }}" @endif>{{ $count }}</span>
          @if($suffix)<span class="ml-1">{{ $suffix }}</span>@endif
        </flux:text>
      @elseif($emptyMessage && $count === 0)
        <flux:text variant="subtle" class="text-sm">
          <span>{{ $emptyMessage }}</span>
        </flux:text>
      @endif
    @else
      @if($total > 0 || !$emptyMessage)
        <flux:text>
          @if($prefix)<span class="mr-1">{{ $prefix }}</span>@endif
          <span class="text-blue-400">{{ $count }}</span>
          <span class="mx-0.5">/</span>
          <span>{{ $total }}</span>
          @if($suffix)<span class="ml-1">{{ $suffix }}</span>@endif
        </flux:text>
      @elseif($emptyMessage && $total === 0)
        <flux:text variant="subtle" class="text-sm">
          <span>{{ $emptyMessage }}</span>
        </flux:text>
      @endif
    @endif
  </div>
@endif
