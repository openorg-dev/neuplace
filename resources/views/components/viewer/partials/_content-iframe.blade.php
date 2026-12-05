<!-- EXTERNAL CONTENT (E-MAILS) -->
<template x-if="layer.type === 'iframe'">
  <div class="px-4 max-md:pb-4 md:px-0 md:pb-0 w-full">
    <div class="w-full">
      {{--
        Corner rounding is intentionally on the iframe itself: doing it on the
        wrapper with transform-gpu + overflow-hidden created an unnecessary
        compositing layer and mask layer, so that was removed.

        NOTE — the black "flick" during scroll is unrelated and still open.
        Cause: this iframe is sandboxed without allow-same-origin (opaque
        origin, separate Chrome OOPIF process). That process only rasterizes
        the intersection area reported by the parent, and that notification is
        asynchronous. While the frame is taller than the viewport, each scroll
        exposes an unrasterized strip showing the background color underneath.
        Tried and ruled out: transform-gpu, will-change:transform, disabling
        backdrop-filter, shortening the iframe (no effect while taller than
        the viewport). The only cure is keeping the frame within the viewport.
      --}}
      <iframe x-ref="contentIframe" :src="layer.url" :data-layer-type="layer.type"
        :key="layer.uniqueKey" class="w-full border-0 block bg-zinc-950 max-md:rounded-xl md:rounded-2xl"
        scrolling="no" style="display: block;"
        sandbox="allow-popups allow-popups-to-escape-sandbox allow-scripts"
        @load="layer.loading = false; $store.stackViewer.setNavigating(false); $store.mediaScreen.announce($el, { reset: true })">
      </iframe>
    </div>
  </div>
</template>
