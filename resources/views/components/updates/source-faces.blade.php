@props([
    // UpdateService::getActiveTags() 'faces' items: name, domain, avatar.
    'faces' => [],
    // Avatar size: xs | sm | md; overlap scales with size.
    'size' => 'xs',
])

@php
  $overlap = match ($size) {
      'md' => '-space-x-3',
      'sm' => '-space-x-2.5',
      default => '-space-x-2',
  };
@endphp

<div {{ $attributes->merge(['class' => "flex items-center {$overlap}"]) }}>
  @foreach ($faces as $face)
    <div class="rounded-full ring-2 ring-zinc-900">
      <x-avatar :name="$face['name']" :domain="$face['domain']" :img-url="$face['avatar']" :size="$size" />
    </div>
  @endforeach
</div>
