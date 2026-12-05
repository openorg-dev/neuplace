<!-- GLOBAL NAVIGATION & HYDRATION PRELOADER -->
<div x-cloak
  x-show="$store.stackViewer.isNavigating || ($store.stackViewer.activeLayer && $store.stackViewer.activeLayer.loading)"
  x-transition:enter="transition opacity duration-300" x-transition:enter-start="opacity-0"
  x-transition:enter-end="opacity-100" x-transition:leave="transition opacity duration-500"
  x-transition:leave-start="opacity-100" x-transition:leave-end="opacity-0"
  class="fixed inset-y-0 right-0 left-0 lg:left-[275px] z-[9999] flex items-center justify-center pointer-events-none transition-all duration-300">
  <div class="flex flex-col items-center gap-3">
    <div class="relative">
      <div class="absolute inset-0 bg-white/20 blur-xl rounded-full animate-pulse"></div>
      <x-phosphor-circle-notch-bold class="size-12 text-white relative z-10 animate-spin" />
    </div>
    <span class="text-xs font-medium text-white/50 tracking-widest uppercase" x-text="'Loading...'"></span>
  </div>
</div>
