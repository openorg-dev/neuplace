<!-- MEDIA SCREEN FLOATING BUTTON (desktop / >= md only; mobile uses the reader bar button) -->
<div x-show="$store.mediaScreen.available && $store.mediaScreen.enabled && $store.mediaScreen.screenChecked"
  x-cloak
  {{-- Anchored to bottom-right; the breadcrumb (pathbar) sits to its left with matching vertical center (bottom-2.5 + h-8 = 26px = pathbar bottom-3 + h-7). --}}
  class="fixed bottom-2.5 right-3 hidden md:flex items-center"
  {{-- Layers use z-index 200 + index * 10; keep this pill above the topmost layer. --}}
  :style="{ zIndex: 200 + $store.stackViewer.stack.length * 10 }">

  @include('components.viewer.partials._media-screen-button', ['buttonClass' => 'cursor-pointer shadow-lg'])
</div>
