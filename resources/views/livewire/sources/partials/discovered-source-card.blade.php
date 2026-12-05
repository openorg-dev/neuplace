@php
  $initialIsFavorite = $source['is_favorite'] ?? ($source['is_favorited'] ?? false);
  $domain = $domain ?? ($source['domain'] ?? ($source['setting']['custom_domain'] ?? ''));
@endphp

<div wire:key="new-source-{{ $source['id'] }}"
  x-data="sourceListItem({{ $source['id'] }}, {{ $source['is_disabled'] ? 'true' : 'false' }}, {{ $initialIsFavorite ? 'true' : 'false' }})"
  x-show="!isDeleted" x-transition.opacity.duration.200ms
  class="relative group cursor-pointer transition-all duration-300 hover:-translate-y-1">

  {{-- Green Shelf (Bottom) --}}
  <div
    class="absolute inset-x-0 -bottom-2 h-14 bg-lime-400 rounded-2xl flex items-end pb-2 px-6 transition-transform duration-300 group-hover:translate-y-1 hidden">
    <div class="flex items-center gap-1.5 text-[10px] font-black tracking-tighter text-black uppercase">
      <x-phosphor-lightning-fill class="size-3" />
      Recently Discovered
    </div>
  </div>

  {{-- Main Dark Card (Top) --}}
  <div @click="
        const pushToStack = (item) => {
            if (window.parent && window.parent.Alpine && window.parent.Alpine.store('stackViewer')) {
                window.parent.Alpine.store('stackViewer').push(item);
            } else if(window.Alpine && window.Alpine.store('stackViewer')) {
                window.Alpine.store('stackViewer').push(item);
            }
        };
        pushToStack({
          type: 'list',
          title: '{{ addslashes($source['name'] ?? $source['source_name']) }}',
          sourceId: {{ $source['id'] }},
          source: {
              name: '{{ addslashes($source['name'] ?? $source['source_name']) }}',
              domain: '{{ $source['domain'] ?? ($source['primary_domain'] ?? '') }}',
              avatar_url: '{{ (new \App\View\Components\Avatar($source['name'] ?? $source['source_name'], $source['domain'] ?? ($source['primary_domain'] ?? '')))->imgUrl }}'
          },
          isSourceFavorited: {{ $initialIsFavorite ? 'true' : 'false' }},
          sourceSlug: '{{ $source['slug'] }}',
          context: 'sources',
          url: '{{ route('sources.viewer', $source['slug']) }}'
        });
      "
    class="relative bg-zinc-800/50 rounded-2xl p-4 border border-white/5  overflow-hidden min-h-[160px] flex flex-col justify-between">




    {{-- Top Info --}}
    <div class="flex justify-between items-start">
      <div class="flex items-center gap-1.5">
        <div class="size-2 rounded-full bg-lime-400 animate-pulse"></div>
        <span class="text-[10px] font-bold text-zinc-400 tracking-wider">NEW DISCOVERY</span>
      </div>
      <div class="flex items-center gap-1 text-[10px] font-bold text-zinc-500 uppercase">
        <x-phosphor-clock class="size-3" />
        @if($source['latest_sent_at'])
          {{ \Carbon\Carbon::parse($source['latest_sent_at'])->diffForHumans() }}
        @else
          Just now
        @endif
      </div>
    </div>

    {{-- Source Identity --}}
    <div class="flex items-center gap-4">
      <div class="shrink-0 relative">
        <x-sources.meta :source="$source" size="lg" showDomain="false" />
      </div>
      <div class="min-w-0 hidden">
        <flux:heading size="xl" class="truncate leading-tight">{{ $source['source_name'] }}</flux:heading>
        <flux:text variant="subtle" class="truncate text-xs">{{ $source['primary_domain'] }}</flux:text>
      </div>
    </div>




    {{-- Bottom Actions --}}
    <div class="grid grid-cols-2 gap-3 mt-auto hidden">
      <flux:button variant="ghost"
        class="bg-white/5 hover:bg-white/10 text-white border-0 py-2.5 flex items-center justify-center gap-2 rounded-xl"
        x-on:click.stop="toggleFavorite()">
        <template x-if="isFavorite"><x-phosphor-star-fill class="size-4 text-amber-300" /></template>
        <template x-if="!isFavorite"><x-phosphor-star class="size-4" /></template>
        <span class="text-xs font-bold">Favorite</span>
      </flux:button>

      <flux:button variant="ghost"
        class="bg-white/5 hover:bg-white/10 text-white border-0 py-2.5 flex items-center justify-center gap-2 rounded-xl"
        x-on:click.stop="toggleDisable()">
        <template x-if="isDisabled"><x-phosphor-eye-slash-fill class="size-4 text-red-400" /></template>
        <template x-if="!isDisabled"><x-phosphor-eye-fill class="size-4" /></template>
        <span class="text-xs font-bold" x-text="isDisabled ? 'Muted' : 'Mute'">Mute</span>
      </flux:button>
    </div>

    {{-- Subtle Gradient Overlay --}}
    <!-- <div class="absolute -top-24 -right-24 size-48 bg-lime-400/5 blur-[100px] rounded-full pointer-events-none"></div> -->
  </div>
</div>