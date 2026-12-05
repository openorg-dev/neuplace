@props([
    'mode' => 'desktop',
    // inline: rendered in-flow next to/below the back button without background; otherwise bottom-right floating bar.
    'inline' => false,
    // layout: horizontal (default) | vertical (stacked below the back arrow in the left gutter)
    'layout' => 'horizontal',
])

<!-- PATH BAR (Finder Style / Breadcrumbs) -->
<div x-cloak x-show="$store.stackViewer && $store.stackViewer.isOpen && $store.stackViewer.stack.filter(l => !$store.stackViewer.isOverlay(l)).length > 1"
  @if ($mode !== 'mobile') data-desktop-pathbar @endif
  @if ($mode === 'mobile')
    x-data="{
      _cachedStack: [],
      get stack() {
          const raw = $store.stackViewer?.stack || [];
          const current = raw
              .map((item, realIndex) => ({ item, realIndex }))
              .filter(({ item }) => !$store.stackViewer.isOverlay(item));
          if (current.length > 1) {
              this._cachedStack = [...current];
          }
          return this._cachedStack;
      },
      get n() { return this.stack.length; },
      get dropdownItems() {
          return this.stack.slice(1).reverse();
      }
    }"
    class="fixed top-6 right-6 z-[10000] pointer-events-none flex justify-end lg:hidden"
  @else
    x-data="{
      _cachedStack: [],
      get stack() {
          const raw = $store.stackViewer?.stack || [];
          const current = raw
              .map((item, realIndex) => ({ item, realIndex }))
              .filter(({ item }) => !$store.stackViewer.isOverlay(item));
          if (current.length > 1) {
              this._cachedStack = [...current];
          }
          return this._cachedStack;
      },
      get n() { return this.stack.length; },
      layerLabel(item) {
          if (!item) return '';
          return item.type === 'iframe'
              ? (item.title || item.slug || item.publicId || 'Update')
              : (item.sourceId
                  ? ($store.sourceState.get(item.sourceId).sourceName || item.title || 'Source')
                  : (item.title || item.context || 'Layer'));
      },
      get showEllipsis() { return this.n > 3; },
      get hiddenItems() {
          if (!this.showEllipsis) return [];
          return {{ $layout === 'vertical' ? 'this.stack.slice(0, this.n - 3)' : 'this.stack.slice(1, this.n - 2).reverse()' }};
      },
      get visibleItems() {
          if (!this.showEllipsis) return this.stack.map((entry, pos) => ({ ...entry, pos, isEllipsis: false }));
          @if ($layout === 'vertical')
          // Vertical layout shows only the last three layers without ellipsis.
          return this.stack.slice(this.n - 3).map((entry, idx) => ({ ...entry, pos: this.n - 3 + idx, isEllipsis: false }));
          @else
          return [
              { ...this.stack[0], pos: 0, isEllipsis: false },
              { isEllipsis: true },
              { ...this.stack[this.n - 2], pos: this.n - 2, isEllipsis: false },
              { ...this.stack[this.n - 1], pos: this.n - 1, isEllipsis: false }
          ];
          @endif
      }
    }"
    @if ($inline)
    class="{{ $layout === 'vertical' ? 'flex flex-col items-start w-full min-w-0 pointer-events-auto' : 'flex items-center min-w-0 pointer-events-auto' }}"
    @else
    {{-- Desktop: compact path indicator in the bottom-right corner. --}}
    class="fixed bottom-3 right-3 z-30 pointer-events-none transition-[right] duration-200 ease-out"
    {{-- Shift left when the Media Screen icon is visible in the corner (right-3 + 32px icon + 8px gap). --}}
    :class="$store.mediaScreen?.available && $store.mediaScreen?.enabled && $store.mediaScreen?.screenChecked ? '!right-[3.25rem]' : ''"
    @endif
  @endif
  x-transition:enter="transition ease-out duration-300 delay-[150ms]" x-transition:enter-start="opacity-0 translate-y-2"
  x-transition:enter-end="opacity-100 translate-y-0" x-transition:leave="transition ease-in duration-200"
  x-transition:leave-start="opacity-100 translate-y-0" x-transition:leave-end="opacity-0 translate-y-2">

  {{-- Component tag cannot be wrapped in @if (slot would be lost); partial holds the content. --}}
  @if ($inline)
    @include('components.viewer.partials._pathbar-items', ['mode' => $mode, 'layout' => $layout])
  @else
    <x-ui.floating-bar :size="$mode === 'mobile' ? 'default' : 'xs'" class="pointer-events-auto">
      @include('components.viewer.partials._pathbar-items', ['mode' => $mode, 'layout' => $layout])
    </x-ui.floating-bar>
  @endif
</div>
