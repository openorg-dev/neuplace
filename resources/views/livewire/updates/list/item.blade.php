@php
  $ts = $update[$timestampField] ?? null;

  if (empty($ts)) {
    $ts = $update['sent_at'] ?? null;
  }

  $humanDate = $ts ? \Carbon\Carbon::parse($ts)->timezone(auth()->user()->timezone)->diffForHumans() : '—';
  $compactDate = \App\Helpers\DateHelper::compactRelative($ts, auth()->user()->timezone);

  $itemId = $update['id'];
  $sectionName = $section ?? 'all';
  $isRead = ($update['read_at'] ?? null) !== null ? 'true' : 'false';
  $isEngaged = ($update['engaged_at'] ?? null) !== null ? 'true' : 'false';
  $forceRead = ($forceRead ?? true) ? 'true' : 'false';

  $showCheckbox = $showCheckbox ?? true;
  $activeId = $activeId ?? null;
  $maxSubjectLength = $maxSubjectLength ?? null;
  $showAvatar = $showAvatar ?? true;
  $showSenderName = $showSenderName ?? true;

  $publicId = $update['public_id'] ?? null;
  $sourceData = $update['source'] ?? [];
  $sourceId = $sourceData['id'] ?? ($update['source_id'] ?? null);
  $sourceSlug = $sourceData['slug'] ?? null;
  $renderUrl = ($publicId && auth()->id())
    ? \App\Support\EmailRenderUrl::generate($publicId, auth()->id())
    : null;

  // Build payload from existing row data to open the reader layer immediately
  $stackPayload = $renderUrl ? [
    'type' => 'iframe',
    'title' => $update['subject'] ?? '—',
    'id' => $itemId,
    'publicId' => $publicId,
    'formatted_date' => $update['formatted_date'] ?? null,
    'sourceType' => $update['source_type'] ?? 'email',
    'context' => $collectionItemType ?? 'updates',
    'url' => $renderUrl,
    'urlIssuedAt' => now()->timestamp,
    'originalUrl' => null,
    'isSaved' => ($update['saved_at'] ?? null) !== null,
    'isNavigation' => false,
    'direction' => null,
    'hasPrev' => false,
    'hasNext' => false,
    'section' => $sectionName,
    'sourceId' => $sourceId,
    'sourceSlug' => $sourceSlug,
    'isSourceFavorited' => (bool) ($sourceData['is_favorite'] ?? false),
    'isSourceWatched' => ($sourceData['watchlist_type'] ?? null) !== null,
    'isSourceDisabled' => (bool) ($sourceData['is_disabled'] ?? false),
    'source' => [
      'id' => $sourceId,
      'name' => $sourceData['name'] ?? ($sourceData['source_name'] ?? 'Unknown'),
      'domain' => $sourceData['domain'] ?? ($sourceData['primary_domain'] ?? ''),
      'slug' => $sourceSlug,
      'source_name' => $sourceData['source_name'] ?? ($sourceData['name'] ?? 'Unknown'),
      'primary_domain' => $sourceData['primary_domain'] ?? '',
      'avatar_url' => $sourceData['avatar_url'] ?? null,
      'source_type' => $sourceData['source_type'] ?? ($update['source_type'] ?? 'email'),
      'is_favorite' => (bool) ($sourceData['is_favorite'] ?? false),
      'is_disabled' => (bool) ($sourceData['is_disabled'] ?? false),
      'is_watched' => ($sourceData['watchlist_type'] ?? null) !== null,
      'watchlist_type' => $sourceData['watchlist_type'] ?? null,
      'metrics' => [
        'unread_count' => $sourceData['unread_count'] ?? 0,
        'total_count' => $sourceData['total_count'] ?? 0,
      ],
    ],
  ] : null;
@endphp

<div wire:key="list-item-{{ $itemId }}" x-data="{
    id: '{{ $itemId }}',
    section: '{{ $sectionName }}',
    isSelected: false,
    isDisabled: false,
    isRead: {{ $isRead }},
    isEngaged: {{ $isEngaged }},
    isSaved: {{ ($update['saved_at'] ?? null) ? 'true' : 'false' }},
    isPenalized: {{ ($update['source']['is_penalized'] ?? false) ? 'true' : 'false' }},
    isVisible: true,
    forceRead: {{ $forceRead }},
    context: '{{ $collectionItemType ?? 'updates' }}',

    openItem(payload) {
        if (this.isDisabled) return;
        // Optimistically mark as read; open reader immediately if URL is fresh (<25m), otherwise fall back to server push
        if (this.forceRead) this.isRead = true;
        const isUrlFresh = payload && payload.urlIssuedAt && ((Date.now() / 1000) - payload.urlIssuedAt) < (25 * 60);
        if (isUrlFresh && window.Alpine?.store('stackViewer')) {
            window.Alpine.store('stackViewer').push(payload);
            this.$wire.selectListItem(this.id, this.section, true);
        } else {
            this.$wire.selectListItem(this.id, this.section, false);
        }
    },

    init() {
        // Register with manager
        this.$dispatch('register-item', {
            id: this.id,
            section: this.section
        });

        const handleDocumentEvent = (e) => {
            if (e.detail.selectionMode === 'global') {
                this.isSelected = !e.detail.excludedIds.includes(this.id);
            } else {
                this.isSelected = e.detail.selectedIds.includes(this.id);
            }
        };

        document.addEventListener('selection-changed', handleDocumentEvent);

        this._docHandler = handleDocumentEvent;

        const processPayload = (payload, eventName) => {
            if (!payload) return;
            if (Array.isArray(payload)) {
                payload.forEach(p => processPayload(p, eventName));
                return;
            }
            const { action, ids, data } = payload;
            
            if (action === 'items_save_toggled') {
                if (ids && (Array.isArray(ids) ? ids.map(String) : [String(ids)]).includes(String(this.id))) {
                    this.isSaved = !!data?.isSaved;
                }
            }
            
            const hasIds = ids && Array.isArray(ids) && ids.length > 0;
            const stringIds = hasIds ? ids.map(String) : [];
            const isMe = hasIds && stringIds.includes(String(this.id));
            
            // Contextual check for bulk actions (only for list status changed)
            let isBulkMatch = false;
            const itemSourceId = String('{{ $update['source']['id'] ?? ($update['source_id'] ?? 'null') }}');
            
            if (!isMe && eventName === 'list_status_changed') {
                if (data && data.source_id && String(data.source_id) === itemSourceId) {
                    if (!hasIds) isBulkMatch = true;
                } else if (data && data.type && String(data.type) === this.context) {
                    if (!hasIds) isBulkMatch = true;
                }
            }
            
            if (!isMe && !isBulkMatch) return;
            
            if (action === 'items_removed') {
                this.handleItemRemoved();
            }
            
            if (action === 'items_read' && this.forceRead) {
                this.isRead = true;
            }
            if (action === 'item_engaged' && this.forceRead) {
                this.isRead = true;
            }
        };
        
        Livewire.on('business.list.status.changed', (...args) => args.forEach(arg => processPayload(arg, 'list_status_changed')));
        Livewire.on('business.update.status.changed', (...args) => args.forEach(arg => processPayload(arg, 'update_status_changed')));

        // Backup listener for source-specific Mark all as read
        Livewire.on('business.source.marked_read', ({ sourceId }) => {
            const itemSourceId = '{{ $update['source']['id'] ?? ($update['source_id'] ?? 'null') }}';
            if (sourceId == itemSourceId && this.forceRead) {
                this.isRead = true;
            }
        });
    },

    handleItemRemoved() {
        if (!this.isVisible) return;

        // 1. Disable
        this.isDisabled = true;

        // 2. Visually hide
        setTimeout(() => {
            this.isVisible = false;
        }, 300);

        // 3. Remove from manager
        setTimeout(() => {
            this.$dispatch('remove-item', {
                id: this.id,
                section: this.section
            });
        }, 350);
    },

    toggle() {
        console.log('Item toggle clicked:', this.id);
        this.$dispatch('toggle-selection', this.id);
    },

    destroy() {
        if (this._handler) {
            document.removeEventListener('selection-changed', this._handler);
        }
    }

}" x-init="init()" x-show="isVisible" x-transition.opacity.duration.300ms @destroy.window="destroy()">

  <x-ui.list-card density="spacious" data-testid="source-card" x-on:click="openItem({{ \Illuminate\Support\Js::from($stackPayload) }})" class="
        md:flex-row md:items-center justify-between gap-1
        mb-2
        cursor-pointer
        " x-bind:class="{
        'ring-1 ring-zinc-400/50 bg-zinc-600/10': isSelected,
        {{-- Currently open row (in Latest below the reader): borderless, light background. --}}
        'bg-white/15': !isSelected && {{ ($activeId && $activeId == $itemId) ? 'true' : 'false' }},
    }">

    <!-- Left side (Actions & Content) -->
    <div class="flex flex-col md:flex-row md:items-center flex-1 min-w-0 gap-0 md:gap-6 self-stretch">

      <div class="hidden" x-on:click.stop="toggle">
        <!-- border-r border-zinc-700/30 -->
        <flux:checkbox x-bind:checked="isSelected" x-bind:disabled="isDisabled" />
      </div>

      <div class="flex flex-row flex-1 min-w-0 cursor-pointer md:items-center transition-opacity" :class="{
            'opacity-50 pointer-events-none': isDisabled,
            'opacity-40': (isRead && forceRead)
        }">

        @if (($showAvatar && !$showSenderName))
        <div class="shrink-0 mr-5 md:w-16 md:mr-0 md:pr-4">            
          <x-sources.meta :source="$update['source'] ?? []" size="md" toggleViewer="true"
                :showAvatar="$showAvatar" :showName="false" />
        </div>     
        @endif

        @if (($showAvatar && $showSenderName))
          <div class="shrink-0 mr-5 md:w-64 md:mr-0 md:pr-4">
            <div class="block md:hidden">
              <x-sources.meta :source="$update['source'] ?? []" size="sm" avatarSize="md" toggleViewer="true"
                :showAvatar="$showAvatar" :showName="false" />
            </div>
            <div class="hidden md:block">
              <x-sources.meta :source="$update['source'] ?? []" size="sm" avatarSize="md" toggleViewer="true"
                :showAvatar="$showAvatar" :showName="$showSenderName" :disableCut="true" />
            </div>
          </div>
        @endif

        {{-- Mobile: subject on top as the title, source · time underneath. Desktop: subject only (source and time have their own columns). --}}
        <div class="flex flex-col gap-1.5 md:gap-2 relative group/subject flex-1 min-w-0">
          <div class="flex items-center gap-2 min-w-0">
            @if (in_array(($update['label'] ?? null), ['important', 'spiking', 'worth_reading']))
            @endif

            <flux:text class="truncate {{ $maxSubjectLength ? '' : (($isRead === 'true') ? 'text-zinc-400' : 'text-zinc-200') }} max-md:text-base max-md:font-medium max-md:text-white"
              x-bind:class="isRead ? 'md:text-zinc-400' : 'md:text-zinc-200'">
              {{ $maxSubjectLength ? Str::limit($update['subject'] ?? '—', $maxSubjectLength) : ($update['subject'] ?? '—') }}
            </flux:text>
          </div>

          <div class="flex md:hidden items-baseline gap-1.5 min-w-0">
            <flux:text variant="subtle" class="truncate">{{ $update['source']['name'] ?? $update['source']['source_name'] ?? 'Unknown' }}</flux:text>
            <flux:text variant="subtle" class="shrink-0" aria-hidden="true">·</flux:text>
            <flux:text variant="subtle" class="shrink-0" title="{{ $humanDate }}">{{ $compactDate }}</flux:text>
          </div>
        </div>
      </div>
    </div>

    <!-- Right side (Actions & Time) -->
    <div class="hidden md:flex md:static md:items-center md:justify-end md:w-56 md:self-stretch shrink-0 md:min-h-[2rem] gap-4">

      <div class="flex items-center justify-end w-full transition-opacity duration-200"
        :class="(isSelected || isSaved || isPenalized) ? '' : ''">
        <div>
          {{-- Keep on a single line so action buttons do not wrap the date. --}}
          <flux:text variant="subtle" class="whitespace-nowrap">
            {{ $humanDate }}
          </flux:text>
        </div>
      </div>

      <!-- Desktop Action Menu (Visible on hover or if selected or if saved or if penalized) -->
      <div class="hidden md:group-hover:flex items-center justify-end transition-opacity duration-200 cursor-default"
        :class="(isSelected || isSaved || (section === 'spotlight' && isPenalized)) ? '!flex' : ''">
        <div class="flex items-center gap-2">

          @php
            $showPlay = $showPlay ?? true;
            $youtubeVideoId = $update['youtube_video_id'] ?? null;
          @endphp

          <div class="flex items-center gap-2">
            @if ($showPlay && $youtubeVideoId)
              <flux:button
                variant="filled"
                size="sm"
                square
                tooltip="Play"
                aria-label="Play"
                x-on:click.stop="
                  const ms = $store.mediaScreen;
                  if (ms && ms.available && ms.enabled && !ms.override && ms.screenOnline) {
                    ms.send({{ Js::from($youtubeVideoId) }});
                  } else {
                    window.open('https://www.youtube.com/watch?v=' + {{ Js::from($youtubeVideoId) }}, '_blank', 'noopener');
                  }
                  $wire.markPlayed({{ Js::from($itemId) }});
                "
              >
                <x-phosphor-play class="size-5 text-zinc-300" />
              </flux:button>
            @endif
            <x-updates.save-toggle :id="$itemId" :isSaved="($update['saved_at'] ?? null) ? true : false" />
          </div>

          @if(($section ?? '') === 'spotlight')
            <div class="flex items-center gap-2">
              <flux:button variant="filled" size="sm" square
                tooltip="Less from this source" aria-label="Less from this source"
                wire:click.stop="lessFromSource({{ $update['source']['id'] ?? 0 }})"
                x-on:click="isPenalized = !isPenalized" class="transition-colors"
                x-bind:class="isPenalized ? 'text-orange-500 bg-orange-500/10 hover:bg-orange-500/20' : ''">

                <template x-if="!isPenalized">
                  <x-phosphor-thumbs-down-bold class="size-5 text-zinc-400" />
                </template>
                <template x-if="isPenalized">
                  <x-phosphor-thumbs-down-fill class="size-5 text-red-400" />
                </template>

              </flux:button>
            </div>
          @endif
        </div>
      </div>
    </div>
  </x-ui.list-card>
</div>