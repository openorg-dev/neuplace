@props([
    'unreadCount' => 0,
])

@php
  $sharedNav = require resource_path('views/components/layouts/app/partials/main-nav.php');
  $mainNav = $sharedNav['items'];
  $isActive = fn ($ctx) => "((\$store.stackViewer?.currentContext || 'updates') === '{$ctx}')";
@endphp

{{-- Single centered floating navigation bar across all viewports. --}}
<nav
  x-data="{
    triggerSearch() {
      const context = $store.stackViewer.currentContext;
      if (context === 'search') {
        const searchInput = document.querySelector('[x-model=\'searchQuery\'], input[type=\'search\'], input[placeholder*=\'Search\']');
        if (searchInput) searchInput.focus();
        return;
      }
      let sourceSlug = null;
      if ($store.stackViewer.activeLayer && $store.stackViewer.activeLayer.sourceSlug) {
        sourceSlug = $store.stackViewer.activeLayer.sourceSlug;
      } else {
        sourceSlug = window.currentSourceSlug || null;
      }
      const params = new URLSearchParams();
      if (sourceSlug) params.set('source', sourceSlug);
      const baseUrl = '{{ route('search.viewer') }}';
      const searchUrl = params.toString() ? `${baseUrl}?${params.toString()}` : baseUrl;
      $store.stackViewer.push({
        type: 'list',
        context: 'search',
        title: 'Search',
        icon: 'magnifying-glass',
        url: searchUrl,
        sourceSlug: sourceSlug
      });
    },
    openSettings() {
      const store = $store.stackViewer;
      if (store.activeLayer && store.activeLayer.context === 'settings') {
        return;
      }
      const existingIndex = store.stack.findLastIndex((l) => l && l.context === 'settings');
      if (existingIndex !== -1) {
        store.jumpTo(existingIndex);
        return;
      }
      store.push({
        type: 'list',
        context: 'settings',
        title: 'Settings',
        icon: 'gear-six',
        url: '{{ route('settings.viewer') }}'
      });
    },
    onShortcut(event) {
      if ($store.contextMenu?.isOpen || document.querySelector('dialog[open]')) return;
      const shortcuts = $store.shortcuts;
      if (!shortcuts) return;
      for (const item of shortcuts.items) {
        if (item.id === 'close') continue;
        if (!shortcuts.matches(item, event)) continue;
        if (item.id === 'search') {
          event.preventDefault();
          this.triggerSearch();
          return;
        }
        if (item.id === 'settings') {
          event.preventDefault();
          this.openSettings();
          return;
        }
      }
    }
  }"
  @keydown.window="onShortcut($event)"
  {{-- Hide nav on overlay layers (mobile aside, Edit) which render full-screen lists/forms. --}}
  x-show="!$store.stackViewer?.isOverlay($store.stackViewer?.activeLayer)"
  x-transition.opacity.duration.150ms
  class="flex justify-center fixed inset-x-0 top-4 z-20 px-2 pointer-events-none"
  aria-label="Main"
>
  <x-ui.floating-bar class="pointer-events-auto">
    <div class="flex items-center gap-2">
      @foreach ($mainNav as $item)
        <x-ui.nav-button :block="false" size="base" marker="none" variant="ghost" active-variant="filled" square active="{{ $isActive($item['context']) }}" click="{!! $item['click'] !!}" title="{{ $item['label'] }}">
          <span class="inline-flex items-center gap-2">
            @switch($item['context'])
              @case('updates') <x-brand.logo-icon class="size-5" containerClass="none" /> @break
              @case('sources') <x-phosphor-database-fill class="size-5" /> @break
              @case('favorites') <x-phosphor-star-fill class="size-5" /> @break
              @case('history') <x-phosphor-clock-counter-clockwise-fill class="size-5" /> @break
            @endswitch
            <span class="sr-only">{{ $item['label'] }}</span>
            @if ($item['context'] === 'updates')
              <span class="hidden">
                <x-ui.count-indicator :count="$unreadCount" count-expr="$store.sourceState.totalUnread" variant="pill" :prefix="null" :empty-message="null" />
              </span>
            @endif
          </span>
        </x-ui.nav-button>
      @endforeach
        <x-ui.nav-button :block="false" size="base" marker="none" variant="ghost" active-variant="filled" square
          active="$store.stackViewer?.currentContext === 'search'" click="triggerSearch()" x-bind:title="$store.shortcuts.titleFor('search', 'Search')" title="Search" aria-label="Search">
          <x-phosphor-magnifying-glass-fill class="size-5" />
        </x-ui.nav-button>

        <x-ui.nav-button :block="false" size="base" marker="none" variant="ghost" active-variant="filled" square
          active="$store.stackViewer?.currentContext === 'settings'"
          click="openSettings()"
          x-bind:title="$store.shortcuts.titleFor('settings', 'Settings')" title="Settings" aria-label="Settings">
          <x-phosphor-gear-six-fill class="size-5" />
        </x-ui.nav-button>
    </div>
  </x-ui.floating-bar>
</nav>
