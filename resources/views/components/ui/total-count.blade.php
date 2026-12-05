@props([
    'count' => 0,
    'entity' => 'item',
    'prefix' => 'Total',
    'emptyMessage' => null,
])

@php
    $emptyText = $emptyMessage ?? 'No ' . Str::plural($entity) . ' found';
@endphp

@if($count > 0)
<flux:text variant="subtle" {{ $attributes }}>
  @if($prefix){{ $prefix }} @endif{{ $count }} {{ Str::plural($entity, $count) }}
</flux:text>
@else
<flux:text variant="subtle" {{ $attributes }}>
  {{ $emptyText }}
</flux:text>
@endif
