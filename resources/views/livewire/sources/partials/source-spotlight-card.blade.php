@props(['spotlight' => null, 'index' => 0])

@php
  $source = $spotlight['source'] ?? [];
  $badge = $spotlight['badge'] ?? null;
  $timeAgo = $spotlight['time_ago'] ?? 'Just now';
  $unreadCount = $source['metrics']['unread_count'] ?? $source['unread_count'] ?? 0;
  $isPrimary = $spotlight['is_primary_signal'] ?? false;
  $isRss = ($source['source_type'] ?? '') === 'rss';

  $initialIsFavorite = $source['is_favorite'] ?? false;
@endphp

<x-ui.list-card wire:key="spotlight-card-{{ $source['id'] }}" variant="card" 
  x-data="sourceListItem({{ $source['id'] }}, {{ ($source['is_disabled'] ?? false) ? 'true' : 'false' }}, {{ $initialIsFavorite ? 'true' : 'false' }})"
  @click="$store.stackViewer.push({
        type: 'list',
        title: '{{ addslashes($source['name'] ?? '') }}',
        sourceId: {{ $source['id'] }},
        source: {{ Js::from($source) }},
        isSourceFavorited: {{ ($source['is_favorite'] ?? false) ? 'true' : 'false' }},
        isSourceDisabled: {{ ($source['is_disabled'] ?? false) ? 'true' : 'false' }},
        sourceSlug: '{{ $source['slug'] ?? '' }}',
        context: 'sources',
        url: '{{ route('sources.viewer', $source['slug'] ?? '') }}'
    })"
  class="cursor-pointer space-y-12">

  <!-- Top Row: Source Meta -->
  <div class="flex justify-between items-start">
    <x-sources.meta :source="$source" size="sm" />
    
    @if($badge)
      <flux:badge :color="match($badge) {
                                                      'Spiking' => 'amber',
                                                      'New' => 'blue',
                                                      'Strong Signal' => 'blue',
                                                      'High Engagement' => 'zinc',
                                                      'Worth a look' => 'teal',
                                                      default => 'zinc'
                                                    }"
        :class="in_array($badge, ['Spiking', 'New']) ? 'animate-pulse shrink-0 ml-2' : 'shrink-0 ml-2'"
        title="{{ $source['top_signals'][0]['label'] ?? 'Strong signal' }}" size="sm">
        {{ $badge }}
      </flux:badge>
    @endif
  </div>

  <!-- Middle Row: Status & Last Update -->
  <div class="flex justify-between items-center">
    <div>
      <x-sources.count :sourceId="$source['id']" variant="status" />
    </div>
  </div>
</x-ui.list-card>