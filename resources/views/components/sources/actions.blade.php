@props([
    'sourceIdExpr' => 'null',
    'originExpr' => 'null',
    'sourceTypeExpr' => 'null',
    'primaryDomainExpr' => 'null',
    'showLabel' => true,
    // false hides the source type in this group (e.g. when shown on the date row in mobile reader).
    'showType' => true,
    'size' => 'sm',
    // Named route on source page; constructed from id in reader.
    'editUrlExpr' => null,
])

@php
  $editUrlExpr = $editUrlExpr ?? "'".url('/sources')."/' + resolvedSourceId + '/edit'";
  $typeButtonClass = $size === 'base'
      ? 'size-10 rounded-full hover:bg-zinc-800/5 dark:hover:bg-white/15'
      : 'size-8 rounded-full hover:bg-zinc-800/5 dark:hover:bg-white/15';
@endphp

<div
  x-data="{
    get resolvedSourceId() { return {{ $sourceIdExpr }}; },
    get sourceState() {
      const id = this.resolvedSourceId;
      if (!id) return {};
      const state = $store.sourceState.sources[String(id)];
      if (!state) {
        $store.sourceState.init(id);
        return $store.sourceState.sources[String(id)] || {};
      }
      return state;
    },
  }"
  x-show="resolvedSourceId"
  x-cloak
  class="flex items-center gap-2 shrink-0"
>
  @if (! $showType)
  @elseif ($showLabel)
    <div class="flex items-center mr-2">
      <x-sources.type-icon
        :originExpr="$originExpr"
        :sourceTypeExpr="$sourceTypeExpr"
        :showLabel="true"
        title="Visit source"
        :linkExpr="'(sourceState && sourceState.sourceDomain) ? sourceState.sourceDomain : (' . $primaryDomainExpr . ')'"
      />
    </div>
    <flux:separator vertical class="my-2" />
  @else
    <x-sources.type-icon
      :originExpr="$originExpr"
      :sourceTypeExpr="$sourceTypeExpr"
      :showLabel="false"
      colorClass="text-current"
      title="Visit source"
      :linkExpr="'(sourceState && sourceState.sourceDomain) ? sourceState.sourceDomain : (' . $primaryDomainExpr . ')'"
      :class="$typeButtonClass"
    />
  @endif
  <flux:button x-on:click="$store.stackViewer.toggleFavorite()" title="Favorite" variant="ghost" :size="$size" square>
    <x-phosphor-star-fill x-show="sourceState.isSourceFavorited" x-cloak class="size-5 text-amber-500" />
    <x-phosphor-star x-show="!sourceState.isSourceFavorited" class="size-5" />
  </flux:button>
  <flux:button x-on:click="$store.stackViewer.toggleWatchlist()" title="Watchlist" variant="ghost" :size="$size" square>
    <x-phosphor-eye-fill x-show="sourceState.isSourceWatched" x-cloak class="size-5 text-amber-500" />
    <x-phosphor-eye x-show="!sourceState.isSourceWatched" class="size-5" />
  </flux:button>
  @if (config('sources.edit_enabled'))
  <flux:button title="Edit source" variant="ghost" :size="$size" square
    @click="if (resolvedSourceId) $store.stackViewer.openEditSource(resolvedSourceId, {{ $editUrlExpr }})">
    <x-phosphor-pencil-simple class="size-5" />
  </flux:button>
  @endif
  <flux:button x-on:click="$store.stackViewer.toggleDisable()" title="Disable Source" variant="ghost" :size="$size" square>
    <x-phosphor-prohibit-fill x-show="sourceState.isSourceDisabled" x-cloak class="size-5 text-red-500" />
    <x-phosphor-prohibit x-show="!sourceState.isSourceDisabled" class="size-5" />
  </flux:button>
</div>
