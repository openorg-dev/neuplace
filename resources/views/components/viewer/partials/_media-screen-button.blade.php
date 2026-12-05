@props([
    'buttonClass' => 'cursor-pointer',
])

@php
  $pillStates = [
      ['show' => '$store.mediaScreen.screenOnline', 'variant' => 'primary', 'color' => 'green', 'icon' => 'text-zinc-900'],
      ['show' => '!$store.mediaScreen.screenOnline', 'variant' => 'primary', 'color' => 'red', 'icon' => 'text-white'],
  ];
@endphp

<div x-data="{
  get mediaScreenLabel() {
    const ms = $store.mediaScreen;
    if (ms.status === 'no-screen') {
      return '{{ __("Media screen isn\'t responding — click to open media screen") }}';
    }
    if (ms.status === 'failed') {
      return '{{ __("Couldn\'t send — click to open media screen") }}';
    }
    if (ms.status === 'sending') {
      return '{{ __('Sending to media screen...') }}';
    }
    if (ms.status === 'sent') {
      return '{{ __('Sent to media screen') }}';
    }
    return ms.screenOnline
      ? '{{ __('Media screen online — click to open media screen') }}'
      : '{{ __('Media screen offline — click to open media screen') }}';
  }
}" class="inline-flex items-center">
  @foreach ($pillStates as $pillState)
    <flux:button :variant="$pillState['variant']" :color="$pillState['color']" size="sm" square
      class="{{ $buttonClass }}"
      x-show="{{ $pillState['show'] }}"
      x-cloak
      @click="window.open('{{ route('media.screen') }}', '_blank', 'noopener')"
      x-bind:title="mediaScreenLabel"
      x-bind:aria-label="mediaScreenLabel">

      {{-- Idle (Online or Offline): TV icon --}}
      <span x-show="$store.mediaScreen.status === 'idle'" class="inline-flex">
        <x-phosphor-monitor-play-fill class="size-4 shrink-0 {{ $pillState['icon'] }}" />
      </span>

      {{-- Sending: spinner --}}
      <span x-show="$store.mediaScreen.status === 'sending'" x-cloak class="inline-flex">
        <x-phosphor-circle-notch-bold class="size-4 animate-spin shrink-0 {{ $pillState['icon'] }}" />
      </span>

      {{-- Sent: check --}}
      <span x-show="$store.mediaScreen.status === 'sent'" x-cloak class="inline-flex">
        <x-phosphor-check-bold class="size-4 shrink-0 {{ $pillState['icon'] }}" />
      </span>

      {{-- No-screen: warning --}}
      <span x-show="$store.mediaScreen.status === 'no-screen'" x-cloak class="inline-flex">
        <x-phosphor-warning-fill class="size-4 shrink-0 {{ $pillState['icon'] }}" />
      </span>

      {{-- Failed: warning --}}
      <span x-show="$store.mediaScreen.status === 'failed'" x-cloak class="inline-flex">
        <x-phosphor-warning-fill class="size-4 shrink-0 {{ $pillState['icon'] }}" />
      </span>

      <span class="sr-only" aria-live="polite" x-text="mediaScreenLabel"></span>
    </flux:button>
  @endforeach
</div>
