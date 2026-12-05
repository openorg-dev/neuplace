<!-- NAVIGATION LAYER (Mobile Save/Close pill; Prev/Next buttons removed in v5, store/server navigation code kept on purpose) -->
<template x-if="index === $store.stackViewer.stack.length - 1 && layer.type === 'iframe'">
  <div class="contents">
    <!-- MOBILE NAVIGATION PILL (Bottom Centre) - SHOWN ONLY BELOW LG -->
    <div class="pointer-events-none fixed bottom-0 inset-x-0 z-[50] lg:hidden flex justify-center pb-4 transition-all duration-300"
      style="padding-bottom: max(1rem, env(safe-area-inset-bottom));">
      <x-ui.floating-bar class="pointer-events-auto">
        <!-- SAVE BUTTON (acts on the open update) -->
        <flux:button @click="$store.stackViewer.toggleSave()" variant="ghost" square class="!rounded-full cursor-pointer"
          aria-label="Save">
          <x-phosphor-bookmark-simple-fill x-show="$store.stackViewer.activeLayer?.isSaved" class="size-4 text-amber-500" />
          <x-phosphor-bookmark-simple x-show="!$store.stackViewer.activeLayer?.isSaved" class="size-4 text-zinc-300" />
        </flux:button>

        <!-- CLOSE BUTTON -->
        <flux:button @click="$store.stackViewer.pop()"
          x-bind:disabled="$store.stackViewer.isNavigating || $store.stackViewer.isCooldown"
          variant="ghost" square class="!rounded-full cursor-pointer" aria-label="Close">
          <x-phosphor-x class="size-4 text-zinc-300" />
        </flux:button>
      </x-ui.floating-bar>
    </div>
  </div>
</template>
