@props(['source', 'isSpotlight' => false, 'isFirst' => false, 'onClick' => null])

@php
  $sourceData = $source['source'] ?? $source;
  $id = $sourceData['id'] ?? null;
  $name = $sourceData['name'] ?? 'Unknown';
  $domain = $sourceData['setting']['custom_domain'] ?? '';
  $unreadCount = $sourceData['unread_count'] ?? 0;
  $isDisabled = $sourceData['is_disabled'] ?? false;
  // Feed unreachable for 24h (SyncRssFeedsJob::markSourceInactive); no notification is sent, shown only via this icon.
  $isUnreachable = ($sourceData['setting']['status'] ?? null) === 'inactive';
  $isFavorite = $sourceData['is_favorite'] ?? false;
  $slug = $sourceData['slug'] ?? '';
  $isRss = ($sourceData['source_type'] ?? '') === 'rss';
  $engagementRate = isset($sourceData['metrics']['engagement_rate'])
      ? (int) $sourceData['metrics']['engagement_rate']
      : 0;
  $isWatched = ($sourceData['watchlist_type'] ?? null) !== null;
  // Watchlist, Favorite, Disable, plus Edit when enabled: sizes the swipe-to-reveal offset.
  $rowActionCount = 3 + (int) config('sources.edit_enabled');

  $onClickAction =
      $onClick ??
      "\$store.stackViewer.push({
      type: 'list',
      title: " .
          Js::from($name) .
          ",
      sourceId: {$id},
      source: {
          name: " .
          Js::from($name) .
          ",
          domain: " .
          Js::from($domain) .
          ",
          avatar_url: " .
          Js::from($sourceData['avatar_url'] ?? '') .
          ",
          metrics: {
              unread_count: count.unreadCount
          }
      },
      sourceSlug: " .
          Js::from($slug) .
          ",
      context: 'sources',
      url: " .
          Js::from(route('sources.viewer', $slug)) .
          "
  })";
@endphp

<x-ui.list-card x-cloak
  wire:key="source-{{ isset($isSpotlight) && $isSpotlight ? 'spotlight-' : 'list-' }}{{ $sourceData['id'] }}"
  x-data="sourceListItem({{ $id }}, {{ $isDisabled ? 'true' : 'false' }}, {{ $isFavorite ? 'true' : 'false' }}, {{ $isWatched ? 'true' : 'false' }}, {{ Js::from($sourceData['name'] ?? '') }}, {{ Js::from($sourceData['domain'] ?? '') }}, {{ $rowActionCount }})" x-on:touchstart.passive="handleTouchStart" x-on:touchmove="handleTouchMove"
  x-on:touchend.passive="handleTouchEnd" x-on:click.outside="closeActions()"
  x-on:click="if (showActions && window.innerWidth < 768) { closeActions(); $event.preventDefault(); $event.stopPropagation(); } else { {!! $onClickAction !!} }"
  class="cursor-pointer !flex-row items-center" x-bind:class="{ 'opacity-50 pointer-events-none cursor-not-allowed': isDisabled }">

    <x-ui.row-actions desktop="inline" :edit-url-expr="Js::from(route('sources.edit', $id))">
      <div class="flex flex-col md:flex-row md:items-center flex-1 gap-1 md:gap-6 min-w-0">
        {{-- Meta and header suffix (unread count) --}}
        <div class="flex items-center gap-3 min-w-0 md:flex-1">
          <x-sources.meta :source="$sourceData" size="md" hideBadge="true" toggleViewer="true" :disableCut="true"
            :editable="false">
            <x-slot:suffix>
              @if ($isUnreachable)
                <flux:tooltip content="{{ __('We could not reach this feed for a while. New items may be missing.') }}">
                  <x-phosphor-warning-circle class="size-4 shrink-0 text-amber-500/80" aria-label="{{ __('Feed unreachable') }}" />
                </flux:tooltip>
              @endif
              <div :style="window.innerWidth < 768 ? `opacity: ${Math.max(0, 1 - (swipeOffset / 60))}; transition: ${isSwiping ? 'none' : 'opacity 200ms ease-out'}; pointer-events: ${showActions ? 'none' : 'auto'};` : ''">
                <x-sources.count :sourceId="$id" variant="badge" size="sm" />
              </div>
            </x-slot:suffix>
          </x-sources.meta>
        </div>

        {{-- Tag pill placed before actions on desktop; hidden on mobile due to space. --}}
        <div class="shrink-0 max-w-[40%] min-w-0 hidden md:flex items-center justify-end text-sm text-zinc-500 dark:text-zinc-400">
          {{-- Hidden on topic source lists to avoid repeating the page header's tag; wrapper remains to keep actions right-aligned. --}}
          @unless ($hideTags ?? false)
            <x-sources.tags :source="$sourceData" size="sm" asButton="true" class="min-w-0" />
          @endunless

          <div class="flex items-center gap-2 min-w-[110px] hidden" x-data="{ percentage: {{ $engagementRate }} }">
            {{-- Visualizer: Geometric Segmented Flow --}}
            <div class="flex gap-1 w-16 h-[4px] items-center">
              @foreach (range(1, 5) as $i)
                <div class="flex-1 h-full rounded-sm"
                  :class="{{ $i }} <= percentage / 20 ? 'bg-blue-500' : 'bg-zinc-700'">
                </div>
              @endforeach
            </div>
            <flux:text class="font-mono" variant="subtle" x-text="percentage + '%' + ''"></flux:text>
          </div>
        </div>
      </div>
    </x-ui.row-actions>
</x-ui.list-card>
