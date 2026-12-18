@php
  $showAvatar = $showAvatar ?? true;
  $showSenderName = $showSenderName ?? true;
  $previewLastUpdate = $previewLastUpdate ?? false;
  $showSourceMeta = $showSourceMeta ?? true;
  $sectionName = $section ?? 'all';
  $listContext = $collectionItemType ?? 'updates';
  $burstSource = $burst['source'] ?? [];
  $burstSourceId = $burstSource['id'] ?? ($burst['items'][0]['source_id'] ?? null);
@endphp

@php
    $burstItemsData = collect($burst['items'])->map(function($item) {
        return [
            'id' => (string) $item['id'],
            'isRead' => !empty($item['read_at'])
        ];
    })->values()->toJson();
@endphp

<div x-data="{
    open: false,
    showAll: false,
    // Desktop: the group is always open (no toggle); mobile keeps the collapsed row.
    isDesktop: window.matchMedia('(min-width: 768px)').matches,
    section: '{{ $sectionName }}',
    context: '{{ $listContext }}',
    sourceId: {{ $burstSourceId ? (int) $burstSourceId : 'null' }},
    items: {{ $burstItemsData }},
    get localUnreadCount() {
        return this.items.filter(i => !i.isRead).length;
    },
    get isSourceDisabled() {
        return this.sourceId ? Alpine.store('sourceState').get(this.sourceId).isSourceDisabled : false;
    },
    get isSourcePenalized() {
        return this.sourceId ? Alpine.store('sourceState').get(this.sourceId).isSourcePenalized : false;
    },
    toggleDisable() {
        if (!this.sourceId) return;
        Alpine.store('sourceState').toggle(this.sourceId, 'isSourceDisabled');
        Livewire.dispatch('toggle-disable', { sourceId: this.sourceId });
    },
    toggleLess() {
        if (!this.sourceId) return;
        Alpine.store('sourceState').toggle(this.sourceId, 'isSourcePenalized');
        this.$wire.lessFromSource(this.sourceId);
    },
    destroy() {
        this._desktopQuery?.removeEventListener('change', this._onViewportChange);
    },
    init() {
        this._desktopQuery = window.matchMedia('(min-width: 768px)');
        this._onViewportChange = (e) => { this.isDesktop = e.matches; };
        this._desktopQuery.addEventListener('change', this._onViewportChange);
        if (this.sourceId) {
            Alpine.store('sourceState').init(this.sourceId, {
                isSourceDisabled: {{ ($burstSource['is_disabled'] ?? false) ? 'true' : 'false' }},
                isSourcePenalized: {{ ($burstSource['is_penalized'] ?? false) ? 'true' : 'false' }},
                sourceName: {{ \Illuminate\Support\Js::from((string) ($burstSource['name'] ?? ($burstSource['source_name'] ?? ''))) }},
                sourceDomain: {{ \Illuminate\Support\Js::from((string) ($burstSource['domain'] ?? ($burstSource['primary_domain'] ?? ''))) }},
            });
        }
        const processPayload = (payload, eventName) => {
            if (!payload) return;
            if (Array.isArray(payload)) {
                payload.forEach(p => processPayload(p, eventName));
                return;
            }
            const { action, ids, data } = payload;
            const hasIds = ids && Array.isArray(ids) && ids.length > 0;
            const stringIds = hasIds ? ids.map(String) : [];
            if (action === 'items_read' || action === 'item_engaged') {
                if (hasIds) {
                    this.items.forEach(item => {
                        if (stringIds.includes(item.id)) item.isRead = true;
                    });
                } else if (eventName === 'list_status_changed') {
                    const matchesSource = data?.source_id && String(data.source_id) === String(this.sourceId);
                    const matchesType = data?.type && String(data.type) === this.context;
                    if (matchesSource || matchesType) {
                        this.items.forEach(item => { item.isRead = true; });
                    }
                }
            }
        };
        Livewire.on('business.update.status.changed', (...args) => args.forEach(arg => processPayload(arg, 'update_status_changed')));
        Livewire.on('business.list.status.changed', (...args) => args.forEach(arg => processPayload(arg, 'list_status_changed')));
        Livewire.on('business.source.marked_read', ({ sourceId }) => {
            if (String(sourceId) === '{{ $burst['source']['id'] ?? '' }}') {
                this.items.forEach(item => { item.isRead = true; });
            }
        });
    }
}" wire:key="burst-container-{{ $burst['id'] }}">
  <x-ui.list-card density="spacious" @click="if (!isDesktop) open = !open"
    class="md:flex-row md:items-center justify-between gap-1 mb-2 cursor-pointer md:cursor-default">
    <div class="flex flex-col md:flex-row md:items-center flex-1 min-w-0 self-stretch">
      <div class="flex flex-row flex-1 min-w-0 md:items-center transition-opacity duration-200" :class="(isSourceDisabled || (section === 'spotlight' && isSourcePenalized)) ? 'opacity-50' : (localUnreadCount === 0 ? 'opacity-40' : '')">
        @if (($showAvatar && !$showSenderName))
        <div class="shrink-0 mr-5 md:w-16 md:mr-0 md:pr-4">            
          <x-sources.meta :source="$burst['source']" size="md" showDomain="false" toggleViewer="true"
                :showAvatar="$showAvatar" :showName="false" />
        </div>     
        @endif

        @if (($showAvatar && $showSenderName))
          <div class="shrink-0 mr-5 md:w-64 md:mr-0 md:pr-4">
            <div class="block md:hidden">
              <x-sources.meta :source="$burst['source']" size="sm" avatarSize="md" showDomain="false" toggleViewer="true"
                :showAvatar="$showAvatar" :showName="false" />
            </div>
            <div class="hidden md:flex items-center gap-3 min-w-0">
              <div class="min-w-0">
                <x-sources.meta :source="$burst['source']" size="sm" avatarSize="md" showDomain="false" toggleViewer="true"
                  :showAvatar="$showAvatar" :showName="$showSenderName" :disableCut="true" />
              </div>
            </div>
          </div>
        @endif

        @php
          $burstSourceName = $burst['source']['name'] ?? $burst['source']['source_name'] ?? 'Unknown';
          $hasPreview = $previewLastUpdate && !empty($burst['items']);
          $previewItem = $hasPreview
              ? (collect($burst['items'])->first(fn($item) => empty($item['read_at'])) ?? $burst['items'][0])
              : null;
          $isBurstItemUnread = !empty($previewItem) && empty($previewItem['read_at']);
          $latestItemTs = collect($burst['items'] ?? [])->pluck('sent_at')->filter()
              ->map(fn($ts) => \Illuminate\Support\Carbon::parse($ts))->max();
          $burstCompactDate = \App\Helpers\DateHelper::compactRelative($latestItemTs, auth()->user()->timezone);
          // The row shows the preview item's subject, so it shows that item's time too (as an update row does).
          $previewTs = $previewItem['sent_at'] ?? null;
          $previewCompactDate = $previewTs ? \App\Helpers\DateHelper::compactRelative($previewTs, auth()->user()->timezone) : null;
          $previewHumanDate = $previewTs ? \Illuminate\Support\Carbon::parse($previewTs)->timezone(auth()->user()->timezone)->diffForHumans() : null;
        @endphp

        {{-- Mobile: preview subject on top as the title, source · time underneath, count + caret on the right (same as update items). --}}
        <div class="flex items-center gap-3 min-w-0 flex-1">
          <div class="flex flex-col gap-1.5 md:gap-2 min-w-0 flex-1">
            @if($hasPreview)
              <div class="flex items-center gap-2 min-w-0 md:pr-[8ch]">
                <div class="truncate min-w-0 text-sm {{ $isBurstItemUnread ? 'text-zinc-200' : 'text-zinc-400/80' }} md:group-hover:text-zinc-300 transition-colors max-md:text-base max-md:font-medium max-md:text-white"
                  :class="localUnreadCount > 0 ? 'md:text-zinc-200' : 'md:text-zinc-400/80'">
                    <span class="opacity-50 mr-2 hidden">&mdash;</span>
                  {{ $previewItem['subject'] ?? '' }}
                </div>
                @if ($previewCompactDate)
                  <flux:text variant="subtle" class="hidden md:block shrink-0 whitespace-nowrap" title="{{ $previewHumanDate }}">{{ $previewCompactDate }}</flux:text>
                @endif
                @if ($showAvatar && $showSenderName)
                  <flux:badge size="sm" class="hidden md:inline-flex shrink-0" x-show="localUnreadCount > 0" x-text="localUnreadCount" x-cloak></flux:badge>
                @endif
              </div>
            @else
              <flux:heading size="lg" class="truncate md:hidden">{{ $burstSourceName }}</flux:heading>
            @endif

            <div class="flex md:hidden items-center gap-1.5 min-w-0">
              @if($hasPreview)
                <flux:text variant="subtle" class="truncate">{{ $burstSourceName }}</flux:text>
                <flux:text variant="subtle" class="shrink-0" aria-hidden="true">·</flux:text>
              @endif
              <flux:text variant="subtle" class="shrink-0">{{ $burstCompactDate }}</flux:text>
              <flux:text class="flex items-center gap-1 shrink-0 ml-1">
                {{-- <x-phosphor-lightning-fill class="size-4 text-blue-400" x-show="localUnreadCount > 0" x-cloak /> --}}
                <flux:badge variant="solid" color="blue" size="xs" x-show="localUnreadCount > 0" class="" x-text="localUnreadCount" x-cloak></flux:badge>
                <span class="opacity-50 text-sm" x-show="localUnreadCount === 0" x-cloak>No new</span>
              </flux:text>
            </div>
          </div>

          <div class="flex md:hidden items-center shrink-0">
            <x-phosphor-caret-down-bold class="size-3 text-zinc-500 transition-transform duration-200" ::class="open ? 'rotate-180' : ''" />
          </div>
        </div>
      </div>
    </div>

    <div class="hidden md:flex items-center gap-4 shrink-0 md:min-h-[2rem] transition-opacity duration-200" :class="(isSourceDisabled || (section === 'spotlight' && isSourcePenalized)) ? 'opacity-50' : (localUnreadCount === 0 ? 'opacity-40' : '')">
        <div class="flex items-center gap-1">
          <div x-show="isSourceDisabled" x-cloak>
            <flux:button size="sm" square variant="ghost" class="transition-colors"
              data-testid="burst-indicator-disable"
              x-on:click.stop="toggleDisable()"
              title="Enable Source" aria-label="Enable Source">
              <x-phosphor-prohibit-fill class="size-5 text-red-500" />
            </flux:button>
          </div>
          @if ($sectionName === 'spotlight')
            <div x-show="isSourcePenalized" x-cloak>
              <flux:button size="sm" square variant="ghost" class="transition-colors"
                data-testid="burst-indicator-less"
                x-on:click.stop="toggleLess()"
                title="Restore source preference" aria-label="Restore source preference">
                <x-phosphor-thumbs-down-fill class="size-5 text-red-400" />
              </flux:button>
            </div>
          @endif
        </div>
      <div class="">
         <flux:text class="flex items-center gap-1">
            {{-- <x-phosphor-lightning-fill class="size-4 text-blue-400" x-show="localUnreadCount > 0" x-cloak /> --}}
            @if (!($showAvatar && $showSenderName))
            <flux:badge variant="solid" color="blue" size="sm" x-show="localUnreadCount > 0" class="" x-text="localUnreadCount" x-cloak></flux:badge>
            @endif
            <span class="opacity-75 text-sm" x-show="localUnreadCount === 0" x-cloak>No new updates</span>
        </flux:text>

      </div>
    </div>
  </x-ui.list-card>

  {{-- Expanded Items --}}
  <div x-show="open || isDesktop" x-collapse x-cloak>

    <div class="ml-4 md:ml-12 space-y-1 border-l-2 border-zinc-800/50 pl-2">
      @foreach (array_slice($burst['items'], 0, 3) as $item)
        @include('livewire.updates.list.item', [
            'update' => $item,
            'forceRead' => true,
            'showAvatar' => false,
            'showSenderName' => false,
            'timestampField' => 'sent_at',
            'showCheckbox' => false,
            'collectionItemType' => $collectionItemType ?? 'updates',
        ])
      @endforeach

      @if ($burst['count'] > 3)
        <div x-show="showAll" x-collapse x-cloak>
          @foreach (array_slice($burst['items'], 3) as $item)
            @include('livewire.updates.list.item', [
                'update' => $item,
                'forceRead' => true,
                'showAvatar' => false,
                'showSenderName' => false,
                'timestampField' => 'sent_at',
                'showCheckbox' => false,
                'collectionItemType' => $collectionItemType ?? 'updates',
            ])
          @endforeach
        </div>

        <div x-show="!showAll" @click="showAll = true" class="flex items-center pt-2 pb-4 pl-4 gap-2 text-zinc-500/70 text-sm hover:text-zinc-300 transition-colors cursor-pointer group">
          <div class="p-1 rounded-md bg-zinc-800/50 group-hover:bg-zinc-700/50 transition-colors">
            <x-phosphor-caret-down-bold class="size-3 shrink-0" />
          </div>
          <span class="font-medium">
            Show {{ $burst['count'] - 3 }} more {{ $burst['count'] - 3 > 1 ? 'messages' : 'message' }}
          </span>
        </div>
      @endif
    </div>
  </div>
</div>
