{{--
  The "..." row action menu: swipe-to-reveal on mobile, inline cluster (desktop="inline") or hover cluster (desktop="hover") at md+.

  Contract: render inside an Alpine scope built with rowActionsState (sourceListItem, or an inline x-data wrapped in
  withRowActions) that also provides isWatched, isFavorite, isSourceDisabled, toggleWatchlist(), toggleFavorite(),
  toggleDisable(). Optional: isSaved + toggleSave() (save), isSourcePenalized + toggleLess() (less), isSelected (desktop="hover").

  With a slot the component wraps the row (Sources): the slot is the foreground that nudges left on open.
  Without a slot (update rows) it renders only the cluster; the caller places it in its right edge, inside a
  `relative` card, and binds rowStyle itself when the row swipes.
  The touch handlers always live on the caller's root, never here.
--}}
@props([
    'desktop' => 'inline',
    'idExpr' => 'id',
    'editUrlExpr' => null,
    'save' => false,
    'less' => false,
    'source' => true,
    'swipe' => true,
])

@php
  $hover = $desktop === 'hover';
  $hasSlot = ! $slot->isEmpty();
  $editOn = (bool) config('sources.edit_enabled');
  $editUrlExpr = $editUrlExpr ?? "'/sources/' + {$idExpr} + '/edit'";

  // Left to right. Stagger index counts from the right (0 = rightmost).
  $order = array_values(array_filter([
    $save ? 'save' : null,
    'watchlist',
    'favorite',
    $editOn ? 'edit' : null,
    'disable',
    $less ? 'less' : null,
  ]));
  $lastPosition = count($order) - 1;
  $staggerOf = fn (string $key): int => $lastPosition - array_search($key, $order, true);

  $defs = [
    'save' => ['flag' => 'isSaved', 'toggle' => 'toggleSave()', 'on' => 'Unsave', 'off' => 'Save', 'fill' => 'phosphor-bookmark-simple-fill', 'line' => 'phosphor-bookmark-simple', 'tone' => 'text-amber-500', 'testid' => 'save-toggle', 'indicator' => 'saved'],
    'watchlist' => ['flag' => 'isWatched', 'toggle' => 'toggleWatchlist()', 'on' => 'Remove from Watchlist', 'off' => 'Add to Watchlist', 'fill' => 'phosphor-eye-fill', 'line' => 'phosphor-eye', 'tone' => 'text-amber-500', 'testid' => null, 'indicator' => 'watchlist'],
    'favorite' => ['flag' => 'isFavorite', 'toggle' => 'toggleFavorite()', 'on' => 'Remove from Favorites', 'off' => 'Add to Favorites', 'fill' => 'phosphor-star-fill', 'line' => 'phosphor-star-bold', 'tone' => 'text-amber-500', 'testid' => null, 'indicator' => 'favorite'],
    'disable' => ['flag' => 'isSourceDisabled', 'toggle' => 'toggleDisable()', 'on' => 'Enable Source', 'off' => 'Disable Source', 'fill' => 'phosphor-prohibit-fill', 'line' => 'phosphor-prohibit', 'tone' => 'text-red-500', 'testid' => null, 'indicator' => 'disable'],
    'less' => ['flag' => 'isSourcePenalized', 'toggle' => 'toggleLess()', 'on' => 'Restore source preference', 'off' => 'Less from this source', 'fill' => 'phosphor-thumbs-down-fill', 'line' => 'phosphor-thumbs-down-bold', 'tone' => 'text-red-400', 'testid' => 'update-row-less', 'indicator' => 'less'],
  ];

  // Same order as the cluster, without Edit (it has no state to indicate).
  $indicatorOrder = array_values(array_filter($order, fn (string $key): bool => $key !== 'edit'));
  // An active indicator keeps "..." visible at rest, so it does not stand alone on the row.
  $anyIndicatorExpr = $indicatorOrder === [] ? 'false' : '('.implode(' || ', array_map(fn (string $key): string => $defs[$key]['flag'], $indicatorOrder)).')';

  $fadeStyle = "window.innerWidth < 768 ? `opacity: \${1 - (swipeOffset / 90)}; transition: \${isSwiping ? 'none' : 'opacity 300ms ease-out'};` : ''";

  // Resting indicators: on desktop (hover) they give way to the cluster on hover, focus, selection and touch devices.
  // Desktop (hover): indicators stay put; the open cluster covers them.
  $indicatorsClass = '';
  $indicatorsBind = $hover
    ? "{ 'pointer-events-none': showActions, 'md:invisible': showActions }"
    : "{ 'pointer-events-none': showActions }";
  // Desktop (hover): "..." appears on hover/focus (always on touch devices) and keeps its space so nothing shifts.
  $triggerClass = $hover
    ? 'md:invisible md:group-hover:visible md:group-focus-within:visible md:[@media(hover:none)]:!visible'
    : '';
@endphp

@if (! $source)
  @if ($hasSlot)
    {{ $slot }}
  @endif
@else
  @if ($hasSlot)
  <div class="relative overflow-hidden w-full flex items-center" data-row-actions data-swipe="{{ $swipe ? 'true' : 'false' }}">
    {{-- Foreground row: nudges left on open; the caller places meta/content in $slot --}}
    <div
      class="source-swipe-row w-full {{ $hover ? '' : 'md:w-auto md:flex-1' }} flex-shrink-0 flex items-center justify-between z-10 gap-4"
      x-bind:style="rowStyle"
    >
      {{ $slot }}
  @else
  <div class="contents" data-row-actions data-swipe="{{ $swipe ? 'true' : 'false' }}">
  @endif

      {{-- Mobile: active indicators and the "..." trigger --}}
      <div class="shrink-0 flex items-center justify-end gap-2 {{ $desktop === 'inline' ? 'md:hidden' : '' }}">
        <div class="flex items-center gap-2 {{ $indicatorsClass }}"
          x-bind:class="{{ $indicatorsBind }}"
          x-bind:style="{{ $fadeStyle }}">
          @foreach ($indicatorOrder as $key)
            @php $d = $defs[$key]; @endphp
            <div x-show="{{ $d['flag'] }}" x-cloak>
              <flux:button square variant="ghost"
                data-testid="update-row-indicator-{{ $d['indicator'] }}"
                x-on:click.stop="{{ $d['toggle'] }}"
                x-bind:title="{{ $d['flag'] }} ? '{{ $d['on'] }}' : '{{ $d['off'] }}'"
                x-bind:aria-label="{{ $d['flag'] }} ? '{{ $d['on'] }}' : '{{ $d['off'] }}'">
                <x-dynamic-component :component="$d['fill']" class="size-5 {{ $d['tone'] }}" x-show="{{ $d['flag'] }}" x-cloak />
                <x-dynamic-component :component="$d['line']" class="size-5 text-zinc-400" x-show="! {{ $d['flag'] }}" x-cloak />
              </flux:button>
            </div>
          @endforeach
        </div>

        <div class="{{ $triggerClass }}"
          x-bind:class="showActions ? 'pointer-events-none md:!invisible' : (((typeof isSelected !== 'undefined' && isSelected) || {{ $anyIndicatorExpr }}) ? 'md:!visible' : '')"
          x-bind:style="{{ $fadeStyle }}">
          <flux:button variant="ghost" square
            title="Source actions"
            aria-label="Source actions"
            data-testid="update-row-actions-trigger-mobile"
            x-bind:aria-expanded="showActions ? 'true' : 'false'"
            x-on:click.stop="showActions ? closeActions() : openActions()">
            <x-phosphor-dots-three-bold class="size-5" />
          </flux:button>
        </div>
      </div>

  @if ($hasSlot)
    </div>
  @endif

    {{-- Revealed cluster. Mobile: slides in from the right edge. Desktop inline: static, always visible. Desktop hover: "..." shows on hover and opens it over the right edge. --}}
    <div
      @if ($hover)
        class="absolute inset-y-0 right-6 md:right-4 flex items-center justify-end z-20 pointer-events-none"
        x-bind:class="showActions ? 'md:pointer-events-auto' : 'md:invisible'"
      @else
        class="absolute inset-y-0 right-0 pointer-events-none md:pointer-events-auto md:static md:w-auto md:pl-4 flex-shrink-0 flex items-center justify-end z-20"
      @endif
      x-bind:style="window.innerWidth < 768 ? `pointer-events: ${showActions ? 'auto' : 'none'};` : ''">
      <div class="flex items-center gap-2 justify-end w-full" x-on:click.stop>
        @foreach ($order as $key)
          <div class="flex items-center justify-end" x-bind:style="actionStyle({{ $staggerOf($key) }})">
            @if ($key === 'edit')
              <flux:button square variant="filled" title="Edit Source" aria-label="Edit Source"
                x-on:click.stop="$store.stackViewer.openEditSource({{ $idExpr }}, {{ $editUrlExpr }})">
                <x-phosphor-pencil-simple class="size-5 text-zinc-400" />
              </flux:button>
            @else
              @php $d = $defs[$key]; @endphp
              <flux:button square variant="filled"
                :data-testid="$d['testid']"
                x-on:click.stop="{{ $d['toggle'] }}"
                x-bind:title="{{ $d['flag'] }} ? '{{ $d['on'] }}' : '{{ $d['off'] }}'"
                x-bind:aria-label="{{ $d['flag'] }} ? '{{ $d['on'] }}' : '{{ $d['off'] }}'">
                <x-dynamic-component :component="$d['fill']" class="size-5 {{ $d['tone'] }}" x-show="{{ $d['flag'] }}" x-cloak />
                <x-dynamic-component :component="$d['line']" class="size-5 text-zinc-400" x-show="! {{ $d['flag'] }}" x-cloak />
              </flux:button>
            @endif
          </div>
        @endforeach
      </div>
    </div>
  </div>
@endif
