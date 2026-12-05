@props(['source' => null, 'skeleton' => false, 'index' => 0, 'simple' => false])

@if ($skeleton)
  <div class="animate-pulse bg-zinc-800/50 rounded-xl p-8 border border-white/5 space-y-4">
    <div class="flex items-center gap-3">
      <div class="size-10 rounded-full bg-zinc-700"></div>
      <div class="h-4 w-24 bg-zinc-700 rounded"></div>
    </div>
    <div class="h-8 w-16 bg-zinc-700 rounded"></div>
    <div class="space-y-2">
      <div class="h-3 w-full bg-zinc-700 rounded"></div>
      <div class="h-3 w-2/3 bg-zinc-700 rounded"></div>
    </div>
  </div>
@else
  @php
    $insights = $source['insights'] ?? [];
    $activityLabel = $insights['activity_label'] ?? 'Normal';
    $relativePerf = $insights['relative_performance'] ?? null;
    $trend = $insights['trend_percentage'] ?? 0;
    $isDisabled = $source['is_disabled'] ?? false;

    $displayTrend = $trend > 0 ? '+' . round($trend) . '%' : round($trend) . '%';
    $trendColor = $trend > 0 ? 'text-emerald-400' : ($trend < 0 ? 'text-rose-400' : 'text-zinc-500');

    $isHighActivity = $activityLabel === 'High';

    // Sparkline calculation
    $stats = $insights['activity_stats'] ?? [0, 0, 0, 0, 0, 0, 0];
    $max = max($stats) ?: 1;
    $points = [];
    $w = 100;
    $h = 30;
    foreach ($stats as $i => $v) {
      $x = ($i / 6) * $w;
      $y = $h - ($v / $max * $h);
      $points[] = "$x,$y";
    }


  @endphp

  @php
    $initialIsFavorite = $source['is_favorite'] ?? false;
  @endphp
  <div wire:key="source-card-{{ $source['id'] }}"
    x-data="sourceListItem({{ $source['id'] }}, {{ $source['is_disabled'] ? 'true' : 'false' }}, {{ $initialIsFavorite ? 'true' : 'false' }})"
    @click="$store.stackViewer.push({
                                        type: 'list',
                                        title: '{{ addslashes($source['name'] ?? ($source['source_name'] ?? '')) }}',
                                        sourceId: {{ $source['id'] }},
                                        source: {
                                          name: '{{ addslashes($source['name'] ?? ($source['source_name'] ?? '')) }}',
                                          domain: '{{ $source['domain'] ?? ($source['primary_domain'] ?? '') }}',
                                          avatar_url: '{{ (new \App\View\Components\Avatar($source['name'] ?? ($source['source_name'] ?? 'Source'), $source['domain'] ?? ($source['primary_domain'] ?? '')))->imgUrl }}',
                                          metrics: {
                                              unread_count: {{ $source['metrics']['unread_count'] ?? 0 }}
                                          }
                                        },
                                        isSourceFavorited: {{ ($source['is_favorite'] ?? false) ? 'true' : 'false' }},
                                        isSourceWatched: {{ isset($source['watchlist_type']) && $source['watchlist_type'] !== null ? 'true' : 'false' }},
                                        isSourceDisabled: {{ ($source['is_disabled'] ?? false) ? 'true' : 'false' }},
                                        sourceSlug: '{{ $source['slug'] }}',
                                        context: 'sources',
                                        url: '{{ route('sources.viewer', $source['slug']) }}'
                                    })"
    class="group relative bg-zinc-800/40 hover:bg-zinc-800/60 rounded-2xl p-6 border border-white/5 transition-all duration-300 cursor-pointer">




    @if($source['is_new'] ?? false)
      <!-- <div class="absolute -top-px left-6 right-6 h-px bg-gradient-to-r from-transparent via-violet-500/50 to-transparent">
                                                                      </div> -->
    @endif

    @if($isHighActivity)
      <!-- <div class="absolute -top-px left-6 right-6 h-px bg-gradient-to-r from-transparent via-orange-500/50 to-transparent">
                                                                      </div> -->
    @endif



    <div class="flex justify-between items-center mb-12">
      <x-sources.meta :source="$source" size="md" showDomain="false" avatarSize="md" :editable="false" />

      {{-- Insights & Explainability --}}
      <div class="flex flex-row items-center items-end gap-2">
        @if($relativePerf)
          <div class="" size="sm">
            <flux:badge>{{ $relativePerf }}</flux:badge>
          </div>
        @endif


      </div>
    </div>

    <div class="flex items-center justify-between gap-4">
      <flux:heading size="lg" x-bind:class="count.unread > 0 ? 'text-teal-400' : 'text-zinc-500'">
        <template x-if="count.unread > 0">
          <span>
            <span x-text="count.unread"></span> New <span x-text="count.unread === 1 ? 'update' : 'updates'"></span>
          </span>
        </template>
        <template x-if="count.unread <= 0">
          <flux:text variant="subtle">All caught up</flux:text>
        </template>
      </flux:heading>

      @if(!$simple)
        <div class="flex-1 max-w-[80px] h-8 self-center opacity-40 group-hover:opacity-100 transition-opacity">
          <svg viewBox="0 0 100 30" class="w-full h-full overflow-visible">
            <path d="M {{ implode(' L ', $points) }}" fill="none" stroke="currentColor" stroke-width="3"
              stroke-linecap="round" stroke-linejoin="round"
              class="{{ $isHighActivity ? 'text-orange-400' : 'text-teal-400' }}" />
          </svg>
        </div>
      @endif


      <div class="flex items-end gap-2 text-right">
        <div class="flex flex-row items-end gap-1">
          <div class="flex items-center gap-2">
            <flux:text variant="subtle">Timing: </flux:text>
            @if($trend !== 0 && !$simple)
              <span class="text-[10px] font-mono font-bold {{ $trendColor }}">{{ $displayTrend }}</span>
            @endif
          </div>
          <flux:text>@if($source['latest_sent_at'])
            {{ \Carbon\Carbon::parse($source['latest_sent_at'])->diffForHumans(short: true) }}
          @else
              <flux:text>Just now</flux:text>
            @endif
          </flux:text>
        </div>
      </div>


    </div>



  </div>
@endif