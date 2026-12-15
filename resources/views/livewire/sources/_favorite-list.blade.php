@php
use Carbon\Carbon;

$now = Carbon::now();
$threshold = $now->copy()->subHours(24);

$collection = collect($sources);

/**
 * Common sort helper
 */
$sortByLatest = fn ($s) =>
    $s['latest_sent_at']
    ?? $s['updated_at']
    ?? null;

/**
 * 1️⃣ PINNED SOURCES (Favorites context only)
 */
// Pinning is disabled when config('asides.pinning_enabled') is false.
$pinningOn = (bool) config('asides.pinning_enabled');
$pinnedSources = $pinningOn && ($context ?? 'favorites') === 'favorites'
    ? $collection
        ->filter(fn ($s) => (bool) ($s['is_pinned'] ?? false))
        ->sortByDesc($sortByLatest)
    : collect();

/**
 * 2️⃣ BASE ACTIVE SOURCES
 * (Excludes pinned and muted in Favorites; excludes muted elsewhere)
 */
$activeBaseSources = $collection
    ->filter(fn ($s) =>
        (! $pinningOn || ($context ?? 'favorites') !== 'favorites' || !($s['is_pinned'] ?? false)) &&
        !($s['is_disabled'] ?? false)
    );

/**
 * 3️⃣ ACTIVE / INACTIVE SMART GROUPING
 * Only group if user has a substantial number of favorites (> 7).
 * This prevents the UI from looking empty for new users, 
 * while keeping the sidebar compact for power users on slow days.
 */
$shouldGroup = $activeBaseSources->count() > 7;

if ($shouldGroup) {
    $activeSources = $activeBaseSources
        ->filter(fn ($s) =>
            !empty($s['latest_sent_at']) &&
            Carbon::parse($s['latest_sent_at'])->gte($threshold)
        )
        ->sortByDesc($sortByLatest);

    $hiddenActiveSources = $activeBaseSources
        ->filter(fn ($s) =>
            empty($s['latest_sent_at']) ||
            Carbon::parse($s['latest_sent_at'])->lt($threshold)
        )
        // Sources that never sent anything go last, whatever their updated_at says.
        ->sortByDesc(fn ($s) => (string) ($s['latest_sent_at'] ?? ''))
        ->values();

    // On a quiet day the list must not look empty: top it up with the latest sources.
    $topUp = max(0, 5 - $activeSources->count());
    $activeSources = $activeSources->concat($hiddenActiveSources->take($topUp));
    $hiddenActiveSources = $hiddenActiveSources->skip($topUp);
} else {
    $activeSources = $activeBaseSources->sortByDesc($sortByLatest);
    $hiddenActiveSources = collect();
}

/**
 * 4️⃣ MUTED
 */
$mutedSources = $collection
    ->filter(fn ($s) => (bool) ($s['is_disabled'] ?? false))
    ->sortByDesc($sortByLatest);

$staggerIndex = 0;
$batchPayloads = \App\Services\Viewer\SourcePayloadBuilder::buildBatch(
    $collection->pluck('id')->map(fn ($id) => (int) $id)->all()
);
@endphp



<div class="flex w-full flex-col items-start gap-4">

  {{-- Pinned Sources --}}
  @if ($pinnedSources->isNotEmpty())
    <x-ui.aside.group heading="Pinned" :sub="true">
      @foreach ($pinnedSources as $source)
        <div class="w-full" wire:key="{{ ($keyPrefix ?? '') . $storeName }}-pinned-{{ $source['id'] }}">
          @include('livewire.sources._favorite-item', [
              'source' => $source,
              'storeName' => $storeName,
              'context' => $context,
              'keyPrefix' => ($keyPrefix ?? '') . $storeName,
              'requireFavorite' => $storeName === 'favorites',
              'requireWatched' => $storeName === 'watchlist',
              'stackPayload' => $batchPayloads[(int) $source['id']] ?? null,
          ])
        </div>
      @endforeach
    </x-ui.aside.group>
  @endif

  @if ($activeSources->isNotEmpty())
    {{-- @if ($pinnedSources->isNotEmpty())
      <flux:separator variant="subtle" />
    @endif --}}
    <x-ui.aside.group>
      @foreach ($activeSources as $source)
        <div class="w-full" wire:key="{{ ($keyPrefix ?? '') . $storeName }}-active-{{ $source['id'] }}">
          @include('livewire.sources._favorite-item', [
              'source' => $source,
              'storeName' => $storeName,
              'context' => $context,
              'keyPrefix' => ($keyPrefix ?? '') . $storeName,
              'requireFavorite' => $storeName === 'favorites',
              'requireWatched' => $storeName === 'watchlist',
              'stackPayload' => $batchPayloads[(int) $source['id']] ?? null,
          ])
        </div>
      @endforeach
    </x-ui.aside.group>
  @endif

  @if ($hiddenActiveSources->isNotEmpty())
    <x-ui.aside.group>
      <div x-cloak @click="$store.favoritesSidebar.toggleInactive()"
        {{-- px-4 aligns the label with row avatars and the section heading icon. --}}
        class="flex items-center gap-2 px-4 cursor-pointer text-zinc-500 hover:text-zinc-300 transition-colors">
        <flux:text variant="subtle" x-text="$store.favoritesSidebar.showInactive ? 'Hide inactive' : 'Show inactive'">Show inactive</flux:text>
      </div>
      {{-- Sources quiet for 24h are dimmed until hovered. --}}
      <div x-show="$store.favoritesSidebar.showInactive" x-collapse x-transition
        class="flex w-full flex-col items-start gap-2 opacity-60 hover:opacity-100 transition-opacity duration-200">
        @foreach ($hiddenActiveSources as $source)
          <div class="w-full" wire:key="{{ ($keyPrefix ?? '') . $storeName }}-inactive-{{ $source['id'] }}">
            @include('livewire.sources._favorite-item', [
                'source' => $source,
                'storeName' => $storeName,
                'context' => $context,
                'keyPrefix' => ($keyPrefix ?? '') . $storeName,
                'requireFavorite' => $storeName === 'favorites',
                'requireWatched' => $storeName === 'watchlist',
                'stackPayload' => $batchPayloads[(int) $source['id']] ?? null,
            ])
          </div>
        @endforeach
      </div>
    </x-ui.aside.group>
  @endif

</div>
