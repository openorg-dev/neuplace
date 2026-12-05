@props([
    'active' => 'false',
    'label' => 'More',
    'closeLabel' => 'Close menu',
])

{{-- Keep the bar open while a hidden item's page is active; close it on navigation away. --}}
<div
  x-data="{ open: false }"
  x-init="open = !!({{ $active }}); $watch(() => !!({{ $active }}), (isActive) => { open = isActive })"
  @click.outside="if (!({{ $active }})) open = false"
  class="flex items-center gap-2"
>

  {{-- Animate width via 0fr to 1fr grid column without needing a fixed content width; inert when closed. --}}
  <div
    class="grid transition-[grid-template-columns,margin] duration-300 ease-[cubic-bezier(0.16,1,0.3,1)] motion-reduce:duration-[120ms]"
    :style="open ? 'grid-template-columns: 1fr' : 'grid-template-columns: 0fr; margin-right: -0.5rem'"
    x-bind:inert="!open"
  >
    <div class="overflow-hidden min-w-0">
      <div
        x-show="open"
        x-cloak
        x-transition:enter="transition-opacity ease-[cubic-bezier(0.16,1,0.3,1)] duration-[260ms] motion-reduce:duration-[120ms]"
        x-transition:enter-start="opacity-0"
        x-transition:enter-end="opacity-100"
        x-transition:leave="transition-opacity ease-[cubic-bezier(0.32,0.72,0,1)] duration-300 motion-reduce:duration-[120ms]"
        x-transition:leave-start="opacity-100"
        x-transition:leave-end="opacity-0"
        data-nav-more-items
        {{-- justify-end keeps items anchored next to the toggle button and clips from the left to prevent jitter. --}}
        class="flex items-center justify-end gap-2"
      >
        {{ $slot }}
      </div>
    </div>
  </div>

  <x-ui.nav-button
    :block="false"
    size="base"
    marker="none"
    variant="ghost"
    active-variant="filled"
    square
    active="!open && ({{ $active }})"
    click="open = !open"
    x-bind:aria-expanded="open"
    x-bind:title="open ? '{{ $closeLabel }}' : '{{ $label }}'"
    x-bind:aria-label="open ? '{{ $closeLabel }}' : '{{ $label }}'"
  >
    <x-phosphor-dots-three-bold x-show="!open" class="size-5" />
    <x-phosphor-x x-show="open" x-cloak class="size-5" />
  </x-ui.nav-button>

  @once
    <style @cspNonce>
      @keyframes navMoreItemIn {
        from {
          opacity: 0;
          transform: translate3d(8px, 0, 0) scale(0.85);
        }
        to {
          opacity: 1;
          transform: translate3d(0, 0, 0) scale(1);
        }
      }

      [data-nav-more-items] > * {
        animation: navMoreItemIn 260ms cubic-bezier(0.16, 1, 0.3, 1) backwards;
      }

      /* Stagger items closest to the toggle button first. */
      [data-nav-more-items] > :nth-last-child(2) {
        animation-delay: 28ms;
      }

      [data-nav-more-items] > :nth-last-child(n+3) {
        animation-delay: 56ms;
      }

      @media (prefers-reduced-motion: reduce) {
        [data-nav-more-items] > * {
          animation: none;
        }
      }
    </style>
  @endonce
</div>
