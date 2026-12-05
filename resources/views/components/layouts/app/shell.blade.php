<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="dark">

<head>
  @include('partials.head')
</head>

<body class="min-h-screen dark:bg-zinc-950 overflow-x-hidden relative" x-data>
  {{-- 🌌 Global Background Image (Subtle & Reactive Layer) --}}
  @persist('global-background')
      <div x-data="{ bg: '{{ auth()->user()->background_image_url ?? '' }}' }" x-on:background-updated.window="bg = $event.detail.url"
        x-show="bg"
        x-transition.opacity.duration.1000ms
        class="fixed inset-0 z-0 pointer-events-none select-none opacity-5 transition-opacity duration-1000">
        <template x-if="bg">
          <img :src="bg" alt="" class="w-full h-full object-cover transition-all duration-1000">
        </template>
      </div>
  @endpersist

  @php
    $globalUnreadCount = auth()->check()
      ? app(\App\Contracts\UpdateQueryService::class)->getUnreadCount(auth()->id())
      : 0;
  @endphp

  <!-- TOPBAR (Fixed, constant height — no JS dependency) -->
  <div class="fixed top-0 left-0 right-0 pointer-events-none pt-4 transition-[translate,opacity] duration-300 ease-out" style="z-index: 10000;"
    x-bind:class="hasStack && $store.stackViewer.chromeHidden ? 'max-lg:-translate-y-full max-lg:opacity-0' : ''"
    x-data="{
      get hasStack() {
          try { return this.$store.stackViewer && this.$store.stackViewer.stack && this.$store.stackViewer.stack.length > 1; } catch (e) { return false; }
      }
  }">
    <div
      class="relative z-10 min-h-[60px] w-full px-4 lg:px-0 desktop-topbar-padding lg:pr-8 flex items-center justify-between pointer-events-none">

      <!-- Left Side Wrapper -->
      <div
        class="topbar-hide-on-sidebar flex items-center justify-between w-full md:w-auto md:justify-start gap-2 md:gap-4 min-w-0">


        {{-- StackViewer back button and optional vertical pathbar. --}}
        <div class="flex flex-col items-start gap-2 shrink-0">
          <div class="flex shrink-0 pointer-events-auto" x-data x-show="$store.stackViewer.isOpen" x-cloak>
            {{-- Use native browser title instead of heavy Flux tooltip. --}}
            <flux:button variant="ghost" square aria-label="Back" title="Back (Esc)"
              @click="$store.stackViewer.pop()"
              x-bind:disabled="$store.stackViewer.isNavigating || $store.stackViewer.isCooldown">
              <x-phosphor-arrow-left class="size-5" />
            </flux:button>
          </div>
        </div>

        <!-- TARGET FOR MENUS -->
        <div class="flex items-center w-full md:w-auto min-w-0">
          <div id="desktop-topbar-left" class="flex items-center justify-between w-full md:w-auto gap-2 md:gap-4 pointer-events-auto min-w-0">
            @include('components.viewer.partials._topbar-page-actions')
          </div>
        </div>
      </div>



      <x-layouts.app.main-nav :unread-count="$globalUnreadCount" />
    </div>
  </div>

  <flux:main data-flux-main x-data x-init="$store.sourceState?.setTotalUnread({{ (int) $globalUnreadCount }})" class="flux-main transition-all duration-300 ease-in-out relative z-10">



    <x-ui.page>

      <!-- ALERTS (document flow — naturally pushes content down, zero CLS) -->
      <livewire:notification-center />

      {{ $slot }}
    </x-ui.page>

  </flux:main>

  <livewire:toast-center />
  <livewire:global-favorite-handler />
  <livewire:global-watchlist-handler />
  <livewire:global-pin-handler />
  <livewire:global-disable-handler />
  <livewire:global-save-handler />
  <livewire:global-mark-read-handler />
  <livewire:sources.modals.delete />
  <livewire:sources.modals.add />
  <livewire:context-action-handler />

  <x-viewer />
  <form id="logout-form" method="POST" action="{{ route('logout') }}" class="hidden">@csrf</form>

  <meta name="user-id" content="{{ auth()->id() }}">
  <meta name="media-screen" content="{{ app(\App\Services\EntitlementService::class)->canUseMediaScreen(auth()->user()) ? '1' : '0' }}">
  <meta name="user-preferences" content="{{ json_encode(auth()->user()->preferences ?? []) }}">

  @stack('scripts')

  @if (!request()->hasHeader('X-Livewire-Navigate'))
    @fluxScripts(['nonce' => app('csp-nonce')])
  @endif


</body>

</html>
