{{--
  Contract: Must be rendered inside an element with Alpine x-data="sourceListItem(...)".
  Provides its own `relative overflow-hidden` wrapper for the revealed right-edge action buttons.
--}}
@props([
    'editUrlExpr' => null,
    'desktopInline' => false,
])

@php
  $editOn = (bool) config('sources.edit_enabled');
  $editUrlExpr = $editUrlExpr ?? "'/sources/' + id + '/edit'";
@endphp

<div class="relative overflow-hidden w-full flex items-center">
  {{-- Foreground row: nudges left on open; caller places meta/content in $slot --}}
  <div
    class="source-swipe-row w-full {{ $desktopInline ? 'md:w-auto md:flex-1' : '' }} flex-shrink-0 flex items-center justify-between z-10 gap-4"
    x-bind:style="rowStyle"
  >
    {{ $slot }}

    {{-- Mobile Active Indicators & "..." Trigger --}}
    <div class="shrink-0 flex items-center justify-end {{ $desktopInline ? 'md:hidden' : '' }}">
      <div class="flex items-center gap-2 mr-2"
        :class="showActions ? 'pointer-events-none' : ''"
        :style="window.innerWidth < 768 ?
            `opacity: ${1 - (swipeOffset / 90)}; transition: ${isSwiping ? 'none' : 'opacity 300ms ease-out'};` : ''">

        <div x-show="isWatched" x-cloak>
          <flux:button x-on:click.stop="toggleWatchlist()" square variant="filled" class="transition-colors"
            x-bind:title="isWatched ? 'Remove from Watchlist' : 'Add to Watchlist'"
            x-bind:class="isWatched ? 'text-amber-500 bg-amber-500/10 hover:bg-amber-500/20' : 'text-zinc-400 hover:bg-zinc-800'">
            <x-phosphor-eye class="size-5 text-zinc-400" x-show="!isWatched" x-cloak />
            <x-phosphor-eye-fill class="size-5 text-amber-500" x-show="isWatched" x-cloak />
          </flux:button>
        </div>

        <div x-show="isFavorite" x-cloak>
          <flux:button x-on:click.stop="toggleFavorite()" square variant="filled" class="transition-colors"
            x-bind:title="isFavorite ? 'Remove from Favorites' : 'Add to Favorites'"
            x-bind:class="isFavorite ? 'text-amber-500 bg-amber-500/10 hover:bg-amber-500/20' : 'text-zinc-400 hover:bg-zinc-800'">
            <x-phosphor-star-fill class="size-5 text-amber-500" x-show="isFavorite" x-cloak />
            <x-phosphor-star-bold class="size-5 text-zinc-400" x-show="!isFavorite" x-cloak />
          </flux:button>
        </div>

        <div x-show="isSourceDisabled" x-cloak>
          <flux:button x-on:click.stop="toggleDisable()" square variant="filled" class="transition-colors"
            x-bind:title="isSourceDisabled ? 'Enable Source' : 'Disable Source'"
            x-bind:class="isSourceDisabled ? 'text-red-500 bg-red-500/10 hover:bg-red-500/20' : 'text-zinc-400 hover:bg-zinc-800'">
            <x-phosphor-prohibit-fill class="size-5 text-red-500" x-show="isSourceDisabled" x-cloak />
            <x-phosphor-prohibit class="size-5 text-zinc-400" x-show="!isSourceDisabled" x-cloak />
          </flux:button>
        </div>
      </div>

      <flux:button variant="ghost" square
        x-bind:class="showActions ? 'pointer-events-none' : ''"
        x-bind:style="window.innerWidth < 768 ?
            `opacity: ${1 - (swipeOffset / 90)}; transition: ${isSwiping ? 'none' : 'opacity 300ms ease-out'};` : ''"
        aria-label="Source actions"
        x-on:click.stop="openActions()">
        <x-phosphor-dots-three-bold class="size-5" />
      </flux:button>
    </div>
  </div>

  {{-- Revealed Action Buttons (Watchlist, Favorite, Edit, Disable) --}}
  <div
    class="absolute inset-y-0 right-0 pointer-events-none {{ $desktopInline ? 'md:pointer-events-auto md:static md:w-auto md:pl-4' : '' }} flex-shrink-0 flex items-center justify-end z-20"
    :style="window.innerWidth < 768 ? `pointer-events: ${showActions ? 'auto' : 'none'};` : ''">
    <div class="flex items-center gap-2 justify-end w-full">
      <flux:button x-on:click.stop="toggleWatchlist()" square variant="filled" class="transition-colors"
        x-bind:style="actionStyle({{ $editOn ? 3 : 2 }})"
        x-bind:title="isWatched ? 'Remove from Watchlist' : 'Add to Watchlist'"
        x-bind:class="isWatched ? 'text-amber-500 bg-amber-500/10 hover:bg-amber-500/20' : 'text-zinc-400 hover:bg-zinc-800'">
        <x-phosphor-eye class="size-5 text-zinc-400" x-show="!isWatched" x-cloak />
        <x-phosphor-eye-fill class="size-5 text-amber-500" x-show="isWatched" x-cloak />
      </flux:button>

      <flux:button x-on:click.stop="toggleFavorite()" square variant="filled"
        class="text-zinc-400 hover:bg-zinc-800 transition-colors" x-bind:style="actionStyle({{ $editOn ? 2 : 1 }})"
        x-bind:title="isFavorite ? 'Remove from Favorites' : 'Add to Favorites'">
        <x-phosphor-star-fill class="size-5 text-amber-500" x-show="isFavorite" x-cloak />
        <x-phosphor-star-bold class="size-5 text-zinc-400" x-show="!isFavorite" x-cloak />
      </flux:button>

      @if ($editOn)
      <flux:button x-on:click.stop="$store.stackViewer.openEditSource(id, {{ $editUrlExpr }})" square variant="filled"
        class="text-zinc-400 hover:bg-zinc-800 transition-colors" title="Edit Source" x-bind:style="actionStyle(1)">
        <x-phosphor-pencil-simple class="size-5 text-zinc-400" />
      </flux:button>
      @endif

      <div class="flex items-center justify-end" x-bind:style="actionStyle(0)">
        <flux:button x-on:click.stop="toggleDisable()" square variant="filled" class="transition-colors"
          x-bind:title="isSourceDisabled ? 'Enable Source' : 'Disable Source'"
          x-bind:class="isSourceDisabled ? 'text-red-500 bg-red-500/10 hover:bg-red-500/20' : 'text-zinc-400 hover:bg-zinc-800'">
          <x-phosphor-prohibit-fill class="size-5 text-red-500" x-show="isSourceDisabled" x-cloak />
          <x-phosphor-prohibit class="size-5 text-zinc-400" x-show="!isSourceDisabled" x-cloak />
        </flux:button>
      </div>
    </div>
  </div>
</div>
