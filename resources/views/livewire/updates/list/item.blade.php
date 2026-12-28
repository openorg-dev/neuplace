@php
  $ts = $update[$timestampField] ?? null;

  if (empty($ts)) {
    $ts = $update['sent_at'] ?? null;
  }

  $humanDate = $ts ? \Carbon\Carbon::parse($ts)->timezone(auth()->user()->timezone)->diffForHumans() : '—';
  $compactDate = \App\Helpers\DateHelper::compactRelative($ts, auth()->user()->timezone);

  $itemId = $update['id'];
  $sectionName = $section ?? 'all';
  $listContext = $collectionItemType ?? 'updates';
  // Swipe-to-reveal only in the main lists; inside the reader layer a horizontal swipe closes the reader (wiki reader.md).
  $rowSwipe = $rowSwipe ?? false;
  // Save, Watchlist, Favorite, Disable, plus Less in Spotlight and Edit when enabled: sizes the swipe-to-reveal offset.
  $rowActionCount = 4 + ($sectionName === 'spotlight' ? 1 : 0) + (int) config('sources.edit_enabled');
  $isRead = ($update['read_at'] ?? null) !== null ? 'true' : 'false';
  $isEngaged = ($update['engaged_at'] ?? null) !== null ? 'true' : 'false';
  $forceRead = ($forceRead ?? true) ? 'true' : 'false';

  $showCheckbox = $showCheckbox ?? true;
  $activeId = $activeId ?? null;
  $maxSubjectLength = $maxSubjectLength ?? null;
  $showAvatar = $showAvatar ?? true;
  $showSenderName = $showSenderName ?? true;
  // Inside a burst group: desktop shows a shared source column; only the lead row fills it.
  $inGroup = $inGroup ?? false;
  $groupLead = $groupLead ?? false;

  $publicId = $update['public_id'] ?? null;
  $sourceData = $update['source'] ?? [];
  $sourceId = $sourceData['id'] ?? ($update['source_id'] ?? null);
  // No source, no menu: a row without one must not swipe to an empty gap.
  $rowSwipe = $rowSwipe && $sourceId;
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

  $openItemCall = 'openItem('.\Illuminate\Support\Js::from($stackPayload).')';
  // In the main lists a tap on an open row closes the menu on mobile instead of opening the item.
  $rowClick = $rowSwipe
    ? 'if (showActions && window.innerWidth < 768) { closeActions(); $event.preventDefault(); $event.stopPropagation(); } else { '.$openItemCall.' }'
    : $openItemCall;
  // Touch handlers exist only when the row swipes; touchmove is not passive because it calls preventDefault.
  $attributesSwipe = new \Illuminate\View\ComponentAttributeBag($rowSwipe ? [
    'x-on:touchstart.passive' => 'handleTouchStart',
    'x-on:touchmove' => 'handleTouchMove',
    'x-on:touchend.passive' => 'handleTouchEnd',
  ] : []);
@endphp

<div wire:key="list-item-{{ $itemId }}" x-data="withRowActions({
    id: '{{ $itemId }}',
    section: '{{ $sectionName }}',
    sourceId: {{ $sourceId ? (int) $sourceId : 'null' }},
    _pendingDisableToastId: null,
    _disableFailedCleanup: null,
    _saveFailedCleanup: null,
    _docHandler: null,
    _unsubs: [],
    isSelected: false,
    isDisabled: false,
    isRead: {{ $isRead }},
    isEngaged: {{ $isEngaged }},
    isSaved: {{ ($update['saved_at'] ?? null) ? 'true' : 'false' }},
    isVisible: true,
    forceRead: {{ $forceRead }},
    context: '{{ $collectionItemType ?? 'updates' }}',

    get isSourceFavorite() {
        return this.sourceId ? Alpine.store('sourceState').get(this.sourceId).isSourceFavorited : false;
    },
    get isSourceWatched() {
        return this.sourceId ? Alpine.store('sourceState').get(this.sourceId).isSourceWatched : false;
    },
    get isSourceDisabled() {
        return this.sourceId ? Alpine.store('sourceState').get(this.sourceId).isSourceDisabled : false;
    },
    get isSourcePenalized() {
        return this.sourceId ? Alpine.store('sourceState').get(this.sourceId).isSourcePenalized : false;
    },
    // Names the shared row-actions component reads.
    get isWatched() {
        return this.isSourceWatched;
    },
    get isFavorite() {
        return this.isSourceFavorite;
    },

    toggleLess() {
        if (!this.sourceId) return;
        Alpine.store('sourceState').toggle(this.sourceId, 'isSourcePenalized');
        this.$wire.lessFromSource(this.sourceId);
    },

    openItem(payload) {
        if (this.isDisabled) return;
        if (this.showActions) { this.closeActions(); return; }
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
        this._unsubs = [];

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
        
        this._unsubs.push(Livewire.on('business.list.status.changed', (...args) => args.forEach(arg => processPayload(arg, 'list_status_changed'))));
        this._unsubs.push(Livewire.on('business.update.status.changed', (...args) => args.forEach(arg => processPayload(arg, 'update_status_changed'))));

        // Backup listener for source-specific Mark all as read
        this._unsubs.push(Livewire.on('business.source.marked_read', ({ sourceId }) => {
            const itemSourceId = '{{ $update['source']['id'] ?? ($update['source_id'] ?? 'null') }}';
            if (sourceId == itemSourceId && this.forceRead) {
                this.isRead = true;
            }
        }));

        if (!this._saveFailedCleanup) {
            this._saveFailedCleanup = Livewire.on('save-toggle-failed', (d) => {
                const p = Array.isArray(d) ? d[0] : d;
                if (String(p?.updateId) === String(this.id)) {
                    this.isSaved = !this.isSaved;
                }
            });
        }

        if (this.sourceId) {
            Alpine.store('sourceState').init(this.sourceId, {
                isSourceFavorited: {{ ($sourceData['is_favorite'] ?? false) ? 'true' : 'false' }},
                isSourceWatched: {{ ($sourceData['watchlist_type'] ?? null) !== null ? 'true' : 'false' }},
                isSourceDisabled: {{ ($sourceData['is_disabled'] ?? false) ? 'true' : 'false' }},
                isSourcePenalized: {{ ($sourceData['is_penalized'] ?? false) ? 'true' : 'false' }},
                sourceName: {{ \Illuminate\Support\Js::from((string) ($sourceData['name'] ?? ($sourceData['source_name'] ?? ''))) }},
                sourceDomain: {{ \Illuminate\Support\Js::from((string) ($sourceData['domain'] ?? ($sourceData['primary_domain'] ?? ''))) }},
            });

            if (!this._disableFailedCleanup) {
                this._disableFailedCleanup = Livewire.on('disable-toggle-failed', (d) => {
                    const p = Array.isArray(d) ? d[0] : d;
                    if (String(p?.sourceId) === String(this.sourceId) && this._pendingDisableToastId) {
                        Alpine.store('toastCenter')?.dismissToast(this._pendingDisableToastId);
                        this._pendingDisableToastId = null;
                    }
                });
            }
        }
    },

    toggleSave() {
        this.isSaved = !this.isSaved;
        Livewire.dispatch('toggle-save', { updateId: this.id });
    },

    toggleWatchlist() {
        if (!this.sourceId) return;
        Alpine.store('sourceState').toggle(this.sourceId, 'isSourceWatched');
        Livewire.dispatch('toggle-watchlist', { sourceId: this.sourceId });
    },

    toggleFavorite() {
        if (!this.sourceId) return;
        Alpine.store('sourceState').toggle(this.sourceId, 'isSourceFavorited');
        Livewire.dispatch('toggle-favorite', { sourceId: this.sourceId });
    },

    toggleDisable() {
        if (!this.sourceId) return;
        const nextState = !this.isSourceDisabled;
        Alpine.store('sourceState').toggle(this.sourceId, 'isSourceDisabled');
        this._pendingDisableToastId = Alpine.store('toastCenter')?.show({
            message: nextState ? 'Source disabled' : 'Source enabled',
            style: 'success',
        }) ?? null;
        Livewire.dispatch('toggle-disable', { sourceId: this.sourceId });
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
        if (this._docHandler) {
            document.removeEventListener('selection-changed', this._docHandler);
            this._docHandler = null;
        }
        (this._unsubs ?? []).forEach((off) => off?.());
        this._unsubs = [];
        this._disableFailedCleanup?.();
        this._disableFailedCleanup = null;
        this._saveFailedCleanup?.();
        this._saveFailedCleanup = null;
    }

}, { buttonCount: {{ $rowActionCount }} })" x-show="isVisible" x-transition.opacity.duration.300ms @destroy.window="destroy()">

  <x-ui.list-card density="spacious" data-testid="source-card" :variant="$inGroup ? 'nested' : 'list'"
    x-on:click="{!! $rowClick !!}"
    x-on:click.outside="closeActions()"
    x-on:keydown.escape.window="if (showActions) closeActions()"
    x-bind:data-row-actions-open="showActions ? '' : null"
    {{ $attributesSwipe }}
    class="
        !flex-row items-center md:flex-row md:items-center justify-between gap-1
        {{ $inGroup ? 'mb-2 md:mb-0' : 'mb-2' }}
        cursor-pointer
        " x-bind:class="{
        'ring-1 ring-zinc-400/50 bg-zinc-600/10': isSelected,
        {{-- Currently open row (in Latest below the reader): borderless, light background. --}}
        'bg-white/15': !isSelected && {{ ($activeId && $activeId == $itemId) ? 'true' : 'false' }},
    }">

    <!-- Left side (Actions & Content) -->
    {{-- Mobile, menu open: the content fades in front of the buttons, as on Sources rows. Update rows have less room
         (larger avatar, one more button, the "..." column beside this block), so the fade ends just before the buttons
         instead of leaving Sources' spare 44px: 88 = 36 (open-offset padding) + 52 ("..." column and gap). --}}
    <div class="source-swipe-row flex flex-col md:flex-row md:items-center flex-1 min-w-0 gap-0 md:gap-6 self-stretch"
      x-bind:style="fadeStyle(88)">

      <div class="hidden" x-on:click.stop="toggle">
        <!-- border-r border-zinc-700/30 -->
        <flux:checkbox x-bind:checked="isSelected" x-bind:disabled="isDisabled" />
      </div>

{{-- Outside the dimmed block: the group's source stays readable when its first row is read. --}}
        @if ($inGroup)
          <div class="hidden md:flex items-center gap-3 shrink-0 md:w-58 min-w-0">
            @if ($groupLead)
              <div class="min-w-0">
                <x-sources.meta :source="$update['source'] ?? []" size="sm" avatarSize="md" toggleViewer="true"
                  :showAvatar="true" :showName="true" :disableCut="true" />
              </div>
            @endif
          </div>
        @endif

      <div class="flex flex-row flex-1 min-w-0 cursor-pointer md:items-center transition-opacity" :class="{
            'opacity-50': isDisabled || isSourceDisabled || (section === 'spotlight' && isSourcePenalized),
            'pointer-events-none': isDisabled,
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
            <div class="hidden md:flex items-center gap-3 min-w-0">
              <div class="min-w-0">
                <x-sources.meta :source="$update['source'] ?? []" size="sm" avatarSize="md" toggleViewer="true"
                  :showAvatar="$showAvatar" :showName="$showSenderName" :disableCut="true" />
              </div>
            </div>
          </div>
        @endif

        {{-- Mobile: subject on top as the title, source · time underneath. Desktop: subject only (source and time have their own columns). --}}
        <div class="flex flex-col gap-1.5 md:gap-2 relative group/subject flex-1 min-w-0">
          <div class="flex items-center gap-2 min-w-0 md:pr-[8ch]">
            @if (in_array(($update['label'] ?? null), ['important', 'spiking', 'worth_reading']))
            @endif

            @php
              $showPlay = $showPlay ?? true;
              $youtubeVideoId = $update['youtube_video_id'] ?? null;
            @endphp

            <flux:text class="truncate {{ $maxSubjectLength ? '' : (($isRead === 'true') ? 'text-zinc-400' : 'text-zinc-200') }} max-md:text-base max-md:font-medium max-md:text-white"
              x-bind:class="isRead ? 'md:text-zinc-400' : 'md:text-zinc-200'">
              {{ $maxSubjectLength ? Str::limit($update['subject'] ?? '—', $maxSubjectLength) : ($update['subject'] ?? '—') }}
            </flux:text>
              <flux:text variant="subtle" class="hidden md:block shrink-0 whitespace-nowrap" title="{{ $humanDate }}"
                x-bind:class="showActions ? 'md:invisible' : ''">{{ $compactDate }}</flux:text>
          @if ($showPlay && $youtubeVideoId)
            {{-- The open actions cluster covers the date and play button: hide them meanwhile. --}}
            <div class="hidden md:flex shrink-0" x-bind:class="showActions ? 'md:invisible' : ''">
              <flux:button
                    variant="filled" class="shrink-0" data-testid="update-row-play"
                    size="xs"
                    square
                    tooltip="Watch"
                    aria-label="Watch"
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
                    <x-phosphor-youtube-logo-fill class="size-3.5 text-zinc-200" />
                  </flux:button>
            </div>
          @endif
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
    <div class="{{ $sourceId ? 'flex' : 'hidden md:flex' }} md:static items-center justify-end md:self-stretch shrink-0 md:min-h-[2rem] gap-4">


      <x-ui.row-actions desktop="hover" :save="true" :less="$sectionName === 'spotlight'" :source="(bool) $sourceId"
        id-expr="sourceId" :swipe="$rowSwipe" />
    </div>
  </x-ui.list-card>
</div>