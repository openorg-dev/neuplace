@props([
  'origin' => null,
  'sourceType' => null,
  'originExpr' => null,
  'sourceTypeExpr' => null,
  'sizeClass' => 'size-5',
  'colorClass' => 'text-zinc-400',
  'marginClass' => '',
  'showLabel' => false,
  'link' => null,
  'linkExpr' => null,
])

@php
  $resolvedLink = null;
  if ($link && !in_array(trim(strtolower($link)), ['no domain', 'n/a', '-', 'null', ''])) {
      if (!str_starts_with($link, 'http://') && !str_starts_with($link, 'https://')) {
          $resolvedLink = 'https://' . ltrim($link, '/');
      } else {
          $resolvedLink = $link;
      }
  }
@endphp

@if($linkExpr)
<a x-data="{
      get resolvedLink() {
          let l = {{ $linkExpr }};
          if (!l || typeof l !== 'string' || ['no domain', 'n/a', '-', 'null', ''].includes(l.trim().toLowerCase())) return null;
          return (!l.startsWith('http://') && !l.startsWith('https://')) ? 'https://' + l.replace(/^\/+/, '') : l;
      }
   }"
   x-bind:href="typeof resolvedLink !== 'undefined' ? resolvedLink : null"
   x-bind:target="(typeof resolvedLink !== 'undefined' && resolvedLink) ? '_blank' : null"
   {{ $attributes->merge(['class' => 'shrink-0 flex items-center justify-center transition-opacity']) }}
   x-bind:class="(typeof resolvedLink !== 'undefined' && resolvedLink) ? 'hover:opacity-80 cursor-pointer' : ''"
>
@else
  @if($resolvedLink)
  <a href="{{ $resolvedLink }}" target="_blank" {{ $attributes->merge(['class' => 'shrink-0 flex items-center justify-center hover:opacity-80 transition-opacity cursor-pointer']) }}>
  @else
  <div {{ $attributes->merge(['class' => 'shrink-0 flex items-center justify-center']) }}>
  @endif
@endif
  @if ($originExpr || $sourceTypeExpr )
    <template x-if="({{ $originExpr ?? 'null' }}) === 'youtube'">
      <div class="flex items-center gap-2">
        <x-phosphor-youtube-logo class="{{ $sizeClass }} {{ $colorClass }} {{ $marginClass }}" />
        @if($showLabel) <flux:text class="text-xs">YouTube</flux:text> @endif
      </div>
    </template>
    <template x-if="({{ $originExpr ?? 'null' }}) !== 'youtube' && ({{ $sourceTypeExpr ?? 'null' }}) === 'rss'">
      <div class="flex items-center gap-2">
        <x-phosphor-rss-simple class="{{ $sizeClass }} {{ $colorClass }} {{ $marginClass }}" />
        @if($showLabel) <flux:text class="text-xs">RSS</flux:text> @endif
      </div>
    </template>
    <template x-if="({{ $originExpr ?? 'null' }}) !== 'youtube' && ({{ $sourceTypeExpr ?? 'null' }}) === 'email'">
      <div class="flex items-center gap-2">
        <x-phosphor-envelope-simple class="{{ $sizeClass }} {{ $colorClass }} {{ $marginClass }}" />
        @if($showLabel) <flux:text class="text-xs">Newsletter</flux:text> @endif
      </div>
    </template>
    <template x-if="(({{ $originExpr ?? 'null' }}) !== 'youtube' && ({{ $sourceTypeExpr ?? 'null' }}) !== 'rss' && ({{ $sourceTypeExpr ?? 'null' }}) !== 'email')">
      <div class="flex items-center gap-2">
        <x-phosphor-clock class="{{ $sizeClass }} {{ $colorClass }} {{ $marginClass }}" />
        @if($showLabel) <flux:text class="text-xs">Unknown</flux:text> @endif
      </div>
    </template>
  @else
    @if (($origin ?? null) === 'youtube')
      <div class="flex items-center gap-2">
        <x-phosphor-youtube-logo class="{{ $sizeClass }} {{ $colorClass }} {{ $marginClass }}" />
        @if($showLabel) <flux:text class="text-xs">YouTube</flux:text> @endif
      </div>
    @elseif (($sourceType ?? null) === 'rss')
      <div class="flex items-center gap-2">
        <x-phosphor-rss-simple class="{{ $sizeClass }} {{ $colorClass }} {{ $marginClass }}" />
        @if($showLabel) <flux:text class="text-xs">RSS</flux:text> @endif
      </div>
    @elseif (($sourceType ?? null) === 'email')
      <div class="flex items-center gap-2">
        <x-phosphor-envelope-simple class="{{ $sizeClass }} {{ $colorClass }} {{ $marginClass }}" />
        @if($showLabel) <flux:text class="text-xs">Newsletter</flux:text> @endif
      </div>
    @else
      <div class="flex items-center gap-2">
        <x-phosphor-clock class="{{ $sizeClass }} {{ $colorClass }} {{ $marginClass }}" />
        @if($showLabel) <flux:text class="text-xs">Unknown</flux:text> @endif
      </div>
    @endif
  @endif
@if($linkExpr || $resolvedLink)
</a>
@else
</div>
@endif
