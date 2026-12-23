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
  // Indicators show the same way in every list (Kaan, 2026-12-18: no hover-only "soft" variant).
  $hideWatchlistIndicator = false;
  $hideFavoriteIndicator = false;
  $hideSavedIndicator = false;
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
    sourceId: {{ $sourceId ? (int) $sourceId : 'null' }},
    actionsOpen: false,
    _pendingDisableToastId: null,
    _disableFailedCleanup: null,
    _saveFailedCleanup: null,
    isSelected: false,
    isDisabled: false,
    isRead: {{ $isRead }},
    isEngaged: {{ $isEngaged }},
    isSaved: {{ ($update['saved_at'] ?? null) ? 'true' : 'false' }},
    isVisible: true,
    forceRead: {{ $forceRead }},
    context: '{{ $collectionItemType ?? 'updates' }}',
    hideWatchlistIndicator: {{ $hideWatchlistIndicator ? 'true' : 'false' }},
    hideFavoriteIndicator: {{ $hideFavoriteIndicator ? 'true' : 'false' }},
    hideSavedIndicator: {{ $hideSavedIndicator ? 'true' : 'false' }},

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
    get hasActiveIndicator() {
        return (this.isSaved && !this.hideSavedIndicator)
            || (this.isSourceWatched && !this.hideWatchlistIndicator)
            || (this.isSourceFavorite && !this.hideFavoriteIndicator)
            || this.isSourceDisabled
            || (this.section === 'spotlight' && this.isSourcePenalized);
    },

    toggleLess() {
        if (!this.sourceId) return;
        Alpine.store('sourceState').toggle(this.sourceId, 'isSourcePenalized');
        this.$wire.lessFromSource(this.sourceId);
    },

    openItem(payload) {
        if (this.isDisabled) return;
        if (this.actionsOpen) { this.actionsOpen = false; return; }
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
        if (this._handler) {
            document.removeEventListener('selection-changed', this._handler);
        }
        this._disableFailedCleanup?.();
        this._disableFailedCleanup = null;
        this._saveFailedCleanup?.();
        this._saveFailedCleanup = null;
    }

}" x-init="init()" x-show="isVisible" x-transition.opacity.duration.300ms @destroy.window="destroy()">

  <x-ui.list-card density="spacious" data-testid="source-card" :variant="$inGroup ? 'nested' : 'list'"
    x-on:click="openItem({{ \Illuminate\Support\Js::from($stackPayload) }})"
    x-on:click.outside="actionsOpen = false"
    x-on:keydown.escape.window="if (actionsOpen) actionsOpen = false"
    x-bind:data-row-actions-open="actionsOpen ? '' : null"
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
    <div class="flex flex-col md:flex-row md:items-center flex-1 min-w-0 gap-0 md:gap-6 self-stretch">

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
              <flux:badge size="sm" class="shrink-0" x-show="localUnreadCount > 0" x-text="localUnreadCount" x-cloak></flux:badge>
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
              <flux:text variant="subtle" class="hidden md:block shrink-0 whitespace-nowrap" title="{{ $humanDate }}">{{ $compactDate }}</flux:text>
          @if ($showPlay && $youtubeVideoId)
            <div class="hidden md:flex shrink-0">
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


      <!-- Desktop Action Menu (Play/Spotlight thumbs-down visible on hover/focus or if selected/open/penalized; active indicators & trigger also visible when an indicator is active) -->
      <div class="flex items-center justify-end transition-opacity duration-200 cursor-default">
        <div class="flex items-center gap-2">

          @php
            $showPlay = $showPlay ?? true;
            $youtubeVideoId = $update['youtube_video_id'] ?? null;
          @endphp


          @if ($sourceId)
            <div class="relative flex flex-row-reverse items-center gap-2 md:group-hover:visible md:focus-within:visible"
              x-bind:class="(isSelected || actionsOpen || hasActiveIndicator) ? '' : 'md:invisible'">
              <flux:button
                variant="filled"
                size="sm"
                square
                class="!hidden md:!inline-flex md:absolute md:right-0 md:top-1/2 md:-translate-y-1/2 md:invisible md:group-hover:visible md:group-focus-within:visible"
                x-bind:class="actionsOpen ? 'md:!visible md:!static md:!translate-y-0' : (isSelected ? 'md:!visible' : '')"
                title="Source actions"
                aria-label="Source actions"
                x-bind:aria-expanded="actionsOpen ? 'true' : 'false'"
                data-testid="update-row-actions-trigger-desktop"
                x-on:click.stop="actionsOpen = !actionsOpen"
              >
                <x-phosphor-dots-three-bold class="size-5 text-zinc-300" />
              </flux:button>

              {{-- Resting state next to active indicators: a quiet ghost button; hover swaps in the filled one above. --}}
              <flux:button
                variant="ghost"
                size="sm"
                square
                class="!hidden md:!inline-flex md:absolute md:right-0 md:top-1/2 md:-translate-y-1/2 md:group-hover:invisible md:group-focus-within:invisible"
                x-bind:class="(hasActiveIndicator && !actionsOpen && !isSelected) ? '' : 'md:!invisible'"
                title="Source actions"
                aria-label="Source actions"
                tabindex="-1"
                x-on:click.stop="actionsOpen = !actionsOpen"
              >
                <x-phosphor-dots-three-bold class="size-5 text-zinc-300" />
              </flux:button>

              <flux:button
                variant="ghost"
                size="sm"
                square
                class="md:hidden"
                title="Source actions"
                aria-label="Source actions"
                x-bind:aria-expanded="actionsOpen ? 'true' : 'false'"
                data-testid="update-row-actions-trigger-mobile"
                x-on:click.stop="actionsOpen = !actionsOpen"
              >
                <x-phosphor-dots-three-bold class="size-5 text-zinc-300" />
              </flux:button>

              {{-- Active Indicators (mobile & desktop while tray is closed) --}}
              <div x-show="!actionsOpen && hasActiveIndicator" x-cloak class="flex items-center gap-2 md:transition-transform md:duration-150 md:group-hover:-translate-x-10 md:group-focus-within:-translate-x-10"
                x-bind:class="(isSelected || hasActiveIndicator) ? 'md:-translate-x-10' : ''">
                @if (!$hideSavedIndicator)
                  <div x-show="isSaved" x-cloak>
                    <flux:button size="sm" square variant="ghost" class="transition-colors"
                      data-testid="update-row-indicator-saved"
                      x-on:click.stop="toggleSave()"
                      x-bind:title="isSaved ? 'Unsave' : 'Save'"
                      x-bind:aria-label="isSaved ? 'Unsave' : 'Save'">
                      <x-phosphor-bookmark-simple-fill class="size-5 text-amber-500" x-show="isSaved" x-cloak />
                      <x-phosphor-bookmark-simple class="size-5 text-zinc-400" x-show="!isSaved" x-cloak />
                    </flux:button>
                  </div>
                @endif

                @if (!$hideWatchlistIndicator)
                  <div x-show="isSourceWatched" x-cloak>
                    <flux:button size="sm" square variant="ghost" class="transition-colors"
                      data-testid="update-row-indicator-watchlist"
                      x-on:click.stop="toggleWatchlist()"
                      x-bind:title="isSourceWatched ? 'Remove from Watchlist' : 'Add to Watchlist'"
                      x-bind:aria-label="isSourceWatched ? 'Remove from Watchlist' : 'Add to Watchlist'">
                      <x-phosphor-eye class="size-5 text-zinc-400" x-show="!isSourceWatched" x-cloak />
                      <x-phosphor-eye-fill class="size-5 text-amber-500" x-show="isSourceWatched" x-cloak />
                    </flux:button>
                  </div>
                @endif

                @if (!$hideFavoriteIndicator)
                  <div x-show="isSourceFavorite" x-cloak>
                    <flux:button size="sm" square variant="ghost" class="transition-colors"
                      data-testid="update-row-indicator-favorite"
                      x-on:click.stop="toggleFavorite()"
                      x-bind:title="isSourceFavorite ? 'Remove from Favorites' : 'Add to Favorites'"
                      x-bind:aria-label="isSourceFavorite ? 'Remove from Favorites' : 'Add to Favorites'">
                      <x-phosphor-star-fill class="size-5 text-amber-500" x-show="isSourceFavorite" x-cloak />
                      <x-phosphor-star-bold class="size-5 text-zinc-400" x-show="!isSourceFavorite" x-cloak />
                    </flux:button>
                  </div>
                @endif

                <div x-show="isSourceDisabled" x-cloak>
                  <flux:button size="sm" square variant="ghost" class="transition-colors"
                    data-testid="update-row-indicator-disable"
                    x-on:click.stop="toggleDisable()"
                    x-bind:title="isSourceDisabled ? 'Enable Source' : 'Disable Source'"
                    x-bind:aria-label="isSourceDisabled ? 'Enable Source' : 'Disable Source'">
                    <x-phosphor-prohibit-fill class="size-5 text-red-500" x-show="isSourceDisabled" x-cloak />
                    <x-phosphor-prohibit class="size-5 text-zinc-400" x-show="!isSourceDisabled" x-cloak />
                  </flux:button>
                </div>

                @if (($section ?? '') === 'spotlight')
                  <div x-show="isSourcePenalized" x-cloak>
                    <flux:button size="sm" square variant="ghost" class="transition-colors"
                      data-testid="update-row-indicator-less"
                      x-on:click.stop="toggleLess()"
                      title="Less from this source" aria-label="Less from this source">
                      <x-phosphor-thumbs-down-fill class="size-5 text-red-400" />
                    </flux:button>
                  </div>
                @endif
              </div>

              <div x-show="actionsOpen" x-cloak x-transition.opacity.duration.150ms x-on:click.stop class="flex items-center gap-2">
                <flux:button size="sm" square variant="filled" class="transition-colors"
                  data-testid="save-toggle"
                  x-on:click.stop="toggleSave(); actionsOpen = false"
                  x-bind:title="isSaved ? 'Unsave' : 'Save'"
                  x-bind:aria-label="isSaved ? 'Unsave' : 'Save'"
                  x-bind:class="isSaved ? 'text-amber-500 bg-amber-500/10 hover:bg-amber-500/20' : 'text-zinc-400 hover:bg-zinc-800'">
                  <x-phosphor-bookmark-simple-fill class="size-5 text-amber-500" x-show="isSaved" x-cloak />
                  <x-phosphor-bookmark-simple class="size-5 text-zinc-400" x-show="!isSaved" x-cloak />
                </flux:button>

                <flux:button size="sm" square variant="filled" class="transition-colors"
                  x-on:click.stop="toggleWatchlist(); actionsOpen = false"
                  x-bind:title="isSourceWatched ? 'Remove from Watchlist' : 'Add to Watchlist'"
                  x-bind:aria-label="isSourceWatched ? 'Remove from Watchlist' : 'Add to Watchlist'"
                  x-bind:class="isSourceWatched ? 'text-amber-500 bg-amber-500/10 hover:bg-amber-500/20' : 'text-zinc-400 hover:bg-zinc-800'">
                  <x-phosphor-eye class="size-5 text-zinc-400" x-show="!isSourceWatched" x-cloak />
                  <x-phosphor-eye-fill class="size-5 text-amber-500" x-show="isSourceWatched" x-cloak />
                </flux:button>

                <flux:button size="sm" square variant="filled" class="transition-colors"
                  x-on:click.stop="toggleFavorite(); actionsOpen = false"
                  x-bind:title="isSourceFavorite ? 'Remove from Favorites' : 'Add to Favorites'"
                  x-bind:aria-label="isSourceFavorite ? 'Remove from Favorites' : 'Add to Favorites'"
                  x-bind:class="isSourceFavorite ? 'text-amber-500 bg-amber-500/10 hover:bg-amber-500/20' : 'text-zinc-400 hover:bg-zinc-800'">
                  <x-phosphor-star-fill class="size-5 text-amber-500" x-show="isSourceFavorite" x-cloak />
                  <x-phosphor-star-bold class="size-5 text-zinc-400" x-show="!isSourceFavorite" x-cloak />
                </flux:button>

                <flux:button size="sm" square variant="filled" class="transition-colors"
                  x-on:click.stop="toggleDisable(); actionsOpen = false"
                  x-bind:title="isSourceDisabled ? 'Enable Source' : 'Disable Source'"
                  x-bind:aria-label="isSourceDisabled ? 'Enable Source' : 'Disable Source'"
                  x-bind:class="isSourceDisabled ? 'text-red-500 bg-red-500/10 hover:bg-red-500/20' : 'text-zinc-400 hover:bg-zinc-800'">
                  <x-phosphor-prohibit-fill class="size-5 text-red-500" x-show="isSourceDisabled" x-cloak />
                  <x-phosphor-prohibit class="size-5 text-zinc-400" x-show="!isSourceDisabled" x-cloak />
                </flux:button>

                @if (($section ?? '') === 'spotlight')
                  <flux:button size="sm" square variant="filled" class="transition-colors"
                    data-testid="update-row-less"
                    x-on:click.stop="toggleLess(); actionsOpen = false"
                    title="Less from this source" aria-label="Less from this source"
                    x-bind:class="isSourcePenalized ? 'text-red-400 bg-red-500/10 hover:bg-red-500/20' : 'text-zinc-400 hover:bg-zinc-800'">
                    <x-phosphor-thumbs-down-fill class="size-5 text-red-400" x-show="isSourcePenalized" x-cloak />
                    <x-phosphor-thumbs-down-bold class="size-5 text-zinc-400" x-show="!isSourcePenalized" x-cloak />
                  </flux:button>
                @endif
              </div>
            </div>
          @endif
        </div>
      </div>
    </div>
  </x-ui.list-card>
</div>