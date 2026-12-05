@php
  $isFavorite = data_get($source, 'is_favorite') ?? data_get($source, 'setting.is_favorite') ?? false;

  // Resolve Avatar URL safely to prevent ORB (Opaque Response Blocking) on YouTube avatars
  $rawAvatarUrl = !empty($source['avatar_url']) ? $source['avatar_url'] : (!empty($source['source_icon']) ? $source['source_icon'] : null);
  if ($rawAvatarUrl && str_contains($rawAvatarUrl, 'yt3.ggpht.com')) {
      $resolvedAvatarUrl = !empty($source['id']) ? "/source-icons/{$source['id']}.jpg" : (new \App\View\Components\Avatar($source['name'] ?? ($source['source_name'] ?? 'Source'), $source['domain'] ?? ($source['primary_domain'] ?? '')))->imgUrl;
  } else {
      $resolvedAvatarUrl = $rawAvatarUrl ?: (new \App\View\Components\Avatar($source['name'] ?? ($source['source_name'] ?? 'Source'), $source['domain'] ?? ($source['primary_domain'] ?? '')))->imgUrl;
  }

  $initialIsFavorite = $source['is_favorite'] ?? ($source['is_favorited'] ?? false);
  $domain = $domain ?? ($source['domain'] ?? ($source['setting']['custom_domain'] ?? ''));
@endphp

<div wire:key="source-{{ $source['id'] }}" x-data="sourceListItem(
    {{ $source['id'] }},
    {{ $source['is_disabled'] ? 'true' : 'false' }},
    {{ $initialIsFavorite ? 'true' : 'false' }}
  )" x-show="!isDeleted" x-transition.opacity.duration.200ms @click="
    const pushToStack = (item) => {
        if (window.parent && window.parent.Alpine && window.parent.Alpine.store('stackViewer')) {
            window.parent.Alpine.store('stackViewer').push(item);
        } else {
            Alpine.store('stackViewer').push(item);
        }
    };
    pushToStack({
      type: 'list',
      title: '{{ addslashes($source['name'] ?? ($source['source_name'] ?? '')) }}',
      sourceId: {{ $source['id'] }},
      source: {
          name: '{{ addslashes($source['name'] ?? ($source['source_name'] ?? '')) }}',
          domain: '{{ $source['domain'] ?? ($source['primary_domain'] ?? '') }}',
          avatar_url: '{{ $resolvedAvatarUrl }}',
          is_disabled: isDisabled,
          metrics: { unread_count: count.unread, monthly_volume: {{ $source['metrics']['monthly_volume'] ?? 0 }}, today_count: {{ $source['metrics']['today_count'] ?? 0 }}, engagement_rate: {{ $source['metrics']['engagement_rate'] ?? 0 }} }
      },
      isSourceFavorited: {{ $initialIsFavorite ? 'true' : 'false' }},
      isSourceDisabled: isDisabled,
      sourceSlug: '{{ $source['slug'] }}',
      context: 'sources',
      url: '{{ route('sources.viewer', $source['slug']) }}'
    });
  " class="
    group
    mt-1
    mb-1
    rounded-lg
   
    cursor-pointer
    transition
    
  ">
  <div class="flex flex-col md:flex-row md:items-center gap-4 md:gap-16 md:py-4 md:px-4 w-full">
    {{-- MOBILE LAYOUT (Current) --}}
    <div class="md:hidden w-full flex flex-col gap-4">
      <div class="flex items-center gap-4 justify-between w-full">
        <flux:button x-on:click.stop="toggleFavorite()" square variant="ghost"
          x-bind:title="isFavorite ? 'Remove from favorites' : 'Add to favorites'">
          <template x-if="isFavorite"><x-phosphor-star-fill class="size-6 text-amber-300" /></template>
          <template x-if="!isFavorite"><x-phosphor-star class="size-6 text-zinc-400" /></template>
        </flux:button>

        <div class="min-w-0 flex-1">
          <x-sources.meta :source="$source" size="md" showDomain="false" editable avatarSize="md" />
        </div>
      </div>

      <div class="flex flex-col gap-2">
        <flux:heading size="xl" class="mb-2" x-bind:class="count.unread > 0 ? 'text-teal-200' : ''"
          x-text="`${count.unread} unread updates`"></flux:heading>
        <div class="min-w-0 flex items-center">
          <template x-if="!isDisabled">
            <flux:text variant="subtle" class="truncate">
              Last update:
              @if($source['latest_sent_at'])
                {{ \Carbon\Carbon::parse($source['latest_sent_at'])->timezone(auth()->user()->timezone)->diffForHumans() }}
              @else
                No updates yet
              @endif
            </flux:text>
          </template>
          <!-- <template x-if="isDisabled">
            <flux:badge size="sm" color="zinc" class="uppercase">Muted</flux:badge>
          </template> -->
        </div>
      </div>

      <div class="flex items-center gap-3 w-full" x-bind:title="percentageText">
        <flux:text class="font-mono" variant="subtle">Engagement</flux:text>

        <div class="flex-1 h-4 bg-zinc-700/50 rounded-full overflow-hidden">
          <div class="h-full bg-violet-500/60 rounded-full transition-all duration-500"
            x-bind:style="`width: ${percentage}%`"></div>
        </div>

        <flux:button x-on:click.stop="toggleDisable()" square variant="ghost" class="flex items-center gap-2">
          <template x-if="isDisabled">
            <div class="flex items-center gap-2">
              <x-phosphor-eye-slash-fill class="size-6 text-red-400" />
              <span class="text-red-400 text-sm font-medium">Muted</span>
            </div>
          </template>
          <template x-if="!isDisabled">
            <div class="flex items-center gap-2">
              <x-phosphor-eye-fill class="size-6 text-green-400" />
              <span class="text-green-400 text-sm font-medium">Active</span>
            </div>
          </template>
        </flux:button>

      </div>
    </div>

    {{-- DESKTOP LAYOUT (5 Points) --}}
    <div class="hidden md:flex flex-row items-center w-full gap-4">
      {{-- 1. Fav Icon --}}
      <div class="shrink-0 w-[64px] flex items-center justify-center">
        <flux:button x-on:click.stop="toggleFavorite()" square variant="ghost" class="shrink-0"
          x-bind:title="isFavorite ? 'Remove from favorites' : 'Add to favorites'">
          <template x-if="isFavorite"><x-phosphor-star-fill class="size-6 text-amber-300" /></template>
          <template x-if="!isFavorite"><x-phosphor-star class="size-6 text-zinc-400" /></template>
        </flux:button>
      </div>

      {{-- 2. Source Meta & Engagement --}}
      <div class="shrink-0 w-[300px]">
        <x-sources.meta :source="$source" size="sm" showDomain="false" editable avatarSize="sm"
          toggleViewer="true" />
      </div>

      {{-- 3. Updates (Counts + Time) --}}
      <div class="shrink-0 w-[140px] flex items-center gap-8">
        <div class="flex items-center gap-2">
          <flux:heading size="md" x-bind:class="count.total > 0 ? 'text-zinc-200' : 'text-zinc-500'"
            class="w-6 h-8 text-center rounded bg-zinc-700/50 font-mono" style="line-height:32px;" x-text="count.total">
          </flux:heading>
          <flux:heading size="md"
            x-bind:class="count.unread > 0 ? 'bg-teal-400/50 text-teal-200 font-mono' : 'bg-zinc-700/50 text-zinc-500'"
            class="w-6 h-8 text-center rounded" style="line-height:32px;" x-text="count.unread">
          </flux:heading>
        </div>

      </div>

      <div class="shrink-0 w-[140px] flex items-center gap-8">

        <flux:text variant="subtle" class="truncate">
          @if($source['latest_sent_at'])
            {{ \Carbon\Carbon::parse($source['latest_sent_at'])->timezone(auth()->user()->timezone)->diffForHumans() }}
          @else
            No updates
          @endif
        </flux:text>
      </div>

      <div class="w-[36px]"></div>


      <div class="w-[140px] flex items-center">
        <div class="flex-1 h-3 bg-zinc-700/50 rounded-full overflow-hidden" x-bind:title="percentageText">
          <div class="h-full bg-violet-500/60 rounded-full transition-all duration-500"
            x-bind:style="`width: ${percentage}%`"></div>
        </div>
      </div>





      <flux:spacer />

      {{-- 4. Status --}}
      <div class=" w-[96px] flex justify-center">
        <flux:button x-on:click.stop="toggleDisable()" variant="filled" size="xs" class="flex items-center ">
          <template x-if="isDisabled">
            <!-- <x-phosphor-eye-slash-fill class="size-6" /> Muted -->
            <span class="text-zinc-400">Muted</span>
          </template>
          <template x-if="!isDisabled">
            <!-- <x-phosphor-eye-fill class="size-6 text-blue-400" /> Active -->
            <span class="text-green-400">Active</span>
          </template>
        </flux:button>
      </div>


      {{-- 5. Action --}}
      <flux:button x-on:click.stop="window.open('https://{{ $domain }}', '_blank');" square variant="ghost">
        <x-phosphor-arrow-line-up-right class="size-6" />
      </flux:button>

    </div>


  </div>

  <flux:separator variant="subtle" />
</div>