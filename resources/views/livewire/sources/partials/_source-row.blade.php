@props(['source' => null, 'index' => 0, 'segments' => [], 'activeSegment' => ''])

@php
  $initialIsFavorite = $source['is_favorite'] ?? ($source['is_favorited'] ?? false);
  $insights = $source['insights'] ?? [];
  $isHot = $insights['is_hot'] ?? false;
  $engagementLabel = $insights['engagement_label'] ?? 'Low';
  $activityLabel = $insights['activity_label'] ?? 'Normal';
  $trend = $insights['trend_percentage'] ?? 0;

  $displayTrend = $trend > 0 ? '+' . round($trend) . '%' : round($trend) . '%';
  $trendColor = $trend > 0 ? 'text-emerald-400' : ($trend < 0 ? 'text-rose-400' : 'text-zinc-500');

  $isHighActivity = $activityLabel === 'High';

  // Sparkline calculation
  $stats = $insights['activity_stats'] ?? [0, 0, 0, 0, 0, 0, 0];
  $max = max($stats) ?: 1;
  $points = [];
  $w = 80;
  $h = 20;
  foreach ($stats as $i => $v) {
    $x = ($i / 6) * $w;
    $y = $h - ($v / $max * $h);
    $points[] = "$x,$y";
  }

  // Engagement Icon/Color
  $engIcon = $engagementLabel === 'High' ? 'phosphor-trend-up-fill' : ($engagementLabel === 'Low' ? 'phosphor-trend-down-fill' : 'phosphor-minus-bold');
  $engColor = $engagementLabel === 'High' ? 'text-emerald-400' : ($engagementLabel === 'Low' ? 'text-rose-400' : 'text-zinc-400');

  // Resolve Avatar URL safely to prevent ORB (Opaque Response Blocking) on YouTube avatars
  $rawAvatarUrl = !empty($source['avatar_url']) ? $source['avatar_url'] : (!empty($source['source_icon']) ? $source['source_icon'] : null);
  if ($rawAvatarUrl && str_contains($rawAvatarUrl, 'yt3.ggpht.com')) {
      $resolvedAvatarUrl = !empty($source['id']) ? "/source-icons/{$source['id']}.jpg" : (new \App\View\Components\Avatar($source['name'] ?? ($source['source_name'] ?? 'Source'), $source['domain'] ?? ($source['primary_domain'] ?? '')))->imgUrl;
  } else {
      $resolvedAvatarUrl = $rawAvatarUrl ?: (new \App\View\Components\Avatar($source['name'] ?? ($source['source_name'] ?? 'Source'), $source['domain'] ?? ($source['primary_domain'] ?? '')))->imgUrl;
  }
@endphp

<div wire:key="source-row-{{ $source['slug'] }}"
  x-data="sourceListItem({{ $source['id'] }}, {{ $source['is_disabled'] ? 'true' : 'false' }}, {{ $initialIsFavorite ? 'true' : 'false' }}, {{ ($source['watchlist_type'] ?? null) !== null ? 'true' : 'false' }})"
  @click.prevent="$store.stackViewer.push({
        type: 'list',
        context: 'sources',
        url: '{{ route('sources.viewer', $source['slug'] ?? '') }}',
        title: '{{ addslashes($source['name'] ?? ($source['source_name'] ?? 'Source')) }}',
        source: {
            id: {{ $source['id'] ?? 'null' }},
            name: '{{ addslashes($source['name'] ?? ($source['source_name'] ?? 'Source')) }}',
            domain: '{{ $source['domain'] ?? ($source['primary_domain'] ?? '') }}',
            slug: '{{ $source['slug'] ?? '' }}',
            avatar_url: '{{ $resolvedAvatarUrl }}',
            metrics: {
                unread_count: {{ $source['metrics']['unread_count'] ?? 0 }}
            }
        },
        sourceId: {{ $source['id'] }},
        isSourceFavorited: {{ $initialIsFavorite ? 'true' : 'false' }},
        sourceSlug: '{{ $source['slug'] }}'
     })"
  class="group cursor-pointer grid grid-cols-1 lg:grid-cols-[0.5fr_2fr_1fr_1.25fr_1.25fr_1fr_1fr] gap-4 py-4 transition-all rounded-xl relative overflow-hidden mb-1"
  x-bind:class="count.unreadCount > 0 ? 'bg-teal-500/[0.03]' : 'bg-zinc-700/5 hover:bg-zinc-800/30'">

  {{-- Glow effect on hover --}}
  <!-- <div
    class="absolute inset-0 bg-gradient-to-r from-teal-500/0 via-teal-500/0 to-teal-500/0 group-hover:via-teal-500/[0.02] transition-all">
  </div> -->

  {{-- Toggles --}}
  <div class="flex items-center justify-center gap-2 relative">
    <flux:button x-on:click.stop="toggleFavorite()" square variant="ghost" class="shrink-0 !px-1"
      x-bind:title="isFavorite ? 'Remove from favorites' : 'Add to favorites'">
      <template x-if="isFavorite"><x-phosphor-star-fill class="size-5 text-amber-300" /></template>
      <template x-if="!isFavorite"><x-phosphor-star class="size-5 text-zinc-400" /></template>
    </flux:button>

    <flux:button x-on:click.stop="toggleWatchlist()" square variant="ghost" class="shrink-0 !px-1"
      x-bind:title="isWatched ? 'Remove Spotlight Alert' : 'Create Spotlight Alert'">
      <template x-if="isWatched"><x-phosphor-bell-ringing-fill class="size-5 text-amber-500" /></template>
      <template x-if="!isWatched"><x-phosphor-bell class="size-5 text-zinc-400 hover:text-amber-500 transition-colors" /></template>
    </flux:button>
  </div>

  {{-- Source Meta --}}
  <div class="flex items-center gap-3 relative">
    <x-sources.meta :source="$source" size="sm" showDomain="false" :editable="true" />sadasd
  </div>

  {{-- Status Messaging (More Aggressive) --}}
  <div class="flex items-center gap-2 relative">
    <x-sources.count :sourceId="$source['id']" variant="status" />
  </div>


  {{-- Engagement --}}
  <div class="flex items-center gap-2 relative">
    <x-dynamic-component :component="$engIcon" class="size-4 {{ $engColor }}" />
    <flux:text class="{{ $engColor }} font-bold text-xs">{{ $engagementLabel }}</flux:text>
  </div>

  {{-- Performance (Sparkline) --}}
  <div class="flex items-center justify-center relative">
    <div class="w-[60px] h-[15px] opacity-80">
      <svg viewBox="0 0 80 20" class="w-full h-full overflow-visible">
        <path d="M {{ implode(' L ', $points) }}" fill="none" stroke="currentColor" stroke-width="3"
          stroke-linecap="round" stroke-linejoin="round" class="{{ $engColor }}" />
      </svg>
    </div>
  </div>

  {{-- Visibility (Mute Toggle) --}}
  <div class="flex items-center justify-center relative">
    <flux:button x-on:click.stop="toggleDisable()" variant="ghost" size="xs"
      class="flex items-center !px-2 bg-zinc-800/50 hover:bg-zinc-700/50 border-white/5">
      <template x-if="isDisabled">
        <div class="flex items-center gap-2">
          <!-- <x-phosphor-eye-slash-fill class="size-6 text-red-400" /> -->
          <span class="text-zinc-400 text-sm font-medium">Muted</span>
        </div>
      </template>
      <template x-if="!isDisabled">
        <div class="flex items-center gap-2">
          <!-- <x-phosphor-eye-fill class="size-6 text-green-400" /> -->
          <span class="text-green-400 text-sm font-medium">Active</span>
        </div>
      </template>
    </flux:button>
  </div>

  {{-- Last Update --}}
  <div class="flex items-center lg:justify-end relative gap-4 pr-6">
    <template x-if="count.unreadCount > 0 && @js($source['latest_sent_at'])">
      <div class="flex flex-col items-end">
        <flux:text variant="subtle">{{ \Carbon\Carbon::parse($source['latest_sent_at'])->diffForHumans(short: true) }}
        </flux:text>
      </div>
    </template>
    <template x-if="count.unreadCount <= 0 || !@js($source['latest_sent_at'])">
      <span class="text-zinc-700 text-[10px] font-black">--</span>
    </template>
  </div>


</div>