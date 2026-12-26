@props([
    // UpdateService::getActiveTags() 'faces' items: name, domain, avatar.
    'faces' => [],
    // Avatar size: xs | sm | md | lg (same as a source row: smaller on mobile); overlap scales with size.
    'size' => 'xs',
])

@php
  $overlap = match ($size) {
      'lg' => '-space-x-5 md:-space-x-6',
      'md' => '-space-x-5',
      'sm' => '-space-x-2.5',
      default => '-space-x-2',
  };
@endphp

<div {{ $attributes->merge(['class' => "flex items-center {$overlap}"]) }}>
  @foreach ($faces as $face)
    <div class="rounded-full ring-2 ring-zinc-900">
      <x-avatar :name="$face['name']" :domain="$face['domain']" :img-url="$face['avatar']" :size="$size"
        :class="$size === 'lg' ? 'size-10 md:size-12' : ''" />
    </div>
  @endforeach
</div>
