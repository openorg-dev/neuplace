@php
  // UI Configuration (Local to View)
  $forceRead = true;
  $showAvatar = true;
  $showSenderName = false;
  $timestampField = $timestampField ?? 'sent_at';
  $icon = false;
  $title = '';

  $srcId = data_get($source, 'id');
  $engagementRate = data_get($source, 'metrics.engagement_rate', 0);
  $unreadCount = (int) (data_get($source, 'metrics.unread_count') ?: data_get($source, 'unread_count', 0));
  $totalCount = (int) (data_get($source, 'metrics.total_count') ?: data_get($source, 'total_count', 0));
@endphp

<x-ui.page>

  <x-ui.page.header x-data="{
      sourceId: {{ $srcId ?? 'null' }},
      engagement: {{ $engagementRate }},
      get counts() { return this.sourceId ? ($store.sourceState.get(this.sourceId) || {}) : {}; }
  }" x-init="if (sourceId) {
      $store.sourceState.init(sourceId, {
          isSourceFavorited: {{ data_get($source, 'is_favorite') ? 'true' : 'false' }},
          isSourceWatched: {{ data_get($source, 'is_watched') ? 'true' : 'false' }},
          isSourceDisabled: {{ data_get($source, 'is_disabled') ? 'true' : 'false' }},
          sourceName: {{ Js::from(data_get($source, 'name') ?? '') }},
          sourceDomain: {{ Js::from(data_get($source, 'domain') ?? '') }},
          unreadCount: {{ $unreadCount }},
          totalCount: {{ $totalCount }}
      });
  }">

    <div class="flex flex-col items-start gap-4 lg:flex-row lg:items-center w-full min-w-0">
      <div class="lg:hidden w-full">
      @if ($srcId)
        <div class="w-full">
        <x-sources.identity-row
          source-id-expr="{{ $srcId }}"
          :name-expr="Js::from(data_get($source, 'name') ?? '')"
          :avatar-url-expr="Js::from(data_get($source, 'avatar_url'))"
          :origin-expr="Js::from($source['origin'] ?? null)"
          :source-type-expr="Js::from($source['source_type'] ?? null)"
          :primary-domain-expr="Js::from($source['primary_domain'] ?? '')"
          :is-disabled-expr="data_get($source, 'is_disabled') ? 'true' : 'false'"
          :is-favorite-expr="data_get($source, 'is_favorite') ? 'true' : 'false'"
          :is-watched-expr="data_get($source, 'is_watched') ? 'true' : 'false'"
          :edit-url-expr="Js::from(route('sources.edit', $srcId))"
        />
        </div>
      @else
        <x-sources.meta :maxLength="24" :source="$source ?? []" variant="heading" size="xl" avatarSize="md" />
      @endif

      </div>

      <div class="hidden lg:block min-w-0 lg:order-1">
        <x-sources.meta :maxLength="24" :source="$source ?? []" variant="heading" size="xl" avatarSize="md" />
      </div>

      <div class="hidden lg:flex items-center gap-6 lg:order-2 lg:ml-auto lg:pl-6">
        <div class="flex flex-wrap items-center gap-4">
          <x-sources.tags :source="$source ?? []" size="sm" asButton="true" />
          @if ($srcId)
            {{-- Live unread count badge from sourceState (mobile only). --}}
            <div class="lg:hidden">
              <x-sources.count :sourceId="$srcId" variant="text" />
            </div>
          @endif
        </div>
        @if ($srcId)
          <flux:button variant="ghost" square class="lg:hidden" @click="$store.stackViewer.markAllAsRead()"
            x-bind:disabled="$store.sourceState.get({{ $srcId }}).unreadCount <= 0"
            title="Mark all as read" aria-label="Mark all as read">
            <x-phosphor-checks class="size-5" />
          </flux:button>
        @endif
      </div>

      @if ($srcId)
        <div class="hidden lg:flex lg:order-4 items-center gap-2 -translate-y-0.5 shrink-0">
          <flux:button variant="ghost" size="sm" square @click="$store.stackViewer.markAllAsRead()"
            x-bind:disabled="$store.sourceState.get({{ $srcId }}).unreadCount <= 0"
            title="Mark all as read" aria-label="Mark all as read">
            <x-phosphor-checks class="size-5" />
          </flux:button>
          <x-sources.actions
            source-id-expr="{{ $srcId }}"
            :origin-expr="Js::from($source['origin'] ?? null)"
            :source-type-expr="Js::from($source['source_type'] ?? null)"
            :primary-domain-expr="Js::from($source['primary_domain'] ?? '')"
            :edit-url-expr="Js::from(route('sources.edit', $srcId))"
            :show-type="false"
          />
        </div>
      @endif
    </div>


    <x-slot:primary>


      <div class="flex items-center gap-6">

        <x-sources.count :sourceId="$source['id']" variant="status" />


        <div class="flex items-center gap-2">
          <flux:button variant="filled" size="sm" square @click="$store.stackViewer.markAllAsRead()"
            x-bind:disabled="$store.sourceState.get({{ $source['id'] }}).unreadCount <= 0"
            title="Mark all as read">
            <x-phosphor-checks class="size-4" />
          </flux:button>

        </div>

      </div>

    </x-slot:primary>


  </x-ui.page.header>


  <x-ui.page.sections>

    <x-ui.infinite-scroll :infinite-scroll-enabled="$infiniteScrollEnabled" :type="$collectionItemType ?? 'updates'" :showAllLoaded="false">

      @if (!empty($groupedUpdates))
        @php
          $tsField = $timestampField ?? 'sent_at';
          $hasToday = collect($groupedUpdates)->contains(function ($u) use ($tsField) {
              $ts = data_get($u, 'type') === 'burst' ? data_get($u, 'latest_timestamp') : data_get($u, $tsField);
              return $ts &&
                  \Carbon\Carbon::parse($ts)
                      ->timezone(auth()->user()->timezone ?? 'UTC')
                      ->isToday();
          });
          $mainTitle = $hasToday ? $todaySectionTitle ?? 'Today\'s activity' : 'Recent updates';
        @endphp

        <x-ui.section-header :title="$mainTitle" />

        @include('livewire.updates.list.index', [
            'updates' => $groupedUpdates,
            'section' => 'all',
            'parentTitle' => $mainTitle,
            'collectionItemType' => $collectionItemType,
            'forceRead' => $forceRead,
            'showAvatar' => $showAvatar,
            'showSenderName' => $showSenderName,
            'timestampField' => $timestampField,
            'showSourceMeta' => false,
            'previewLastUpdate' => true,
        ])
      @else
        @php
          $status = $this->activeSource?->status_meta ?? 'success';
        @endphp

        <div class="mt-12">
          @if ($status === \App\Models\Source::STATUS_PENDING || $status === \App\Models\Source::STATUS_PROCESSING)
            <x-ui.empty-state>
              <x-slot:icon>
                <x-phosphor-arrows-clockwise class="size-12 mx-auto text-teal-500 animate-spin-slow mb-4" />
              </x-slot:icon>
              <flux:heading level="3" size="lg" class="mb-2">Fetching Updates...</flux:heading>
              <flux:text variant="subtle" class="max-w-xs mx-auto">
                We're currently fetching the latest content for
                <strong>{{ $this->activeSource?->display_name ?? 'this source' }}</strong>. Please check back in a
                few
                seconds.
              </flux:text>
            </x-ui.empty-state>
          @elseif ($status === \App\Models\Source::STATUS_FAILED)
            <x-ui.empty-state>
              <x-slot:icon>
                <x-phosphor-warning-octagon class="size-12 mx-auto text-red-500 mb-4" />
              </x-slot:icon>
              <flux:heading level="3" size="lg" class="mb-2">Sync Connection Issue</flux:heading>
              <flux:text variant="subtle" class="max-w-xs mx-auto">
                We encountered an error while trying to reach this feed. We'll try again automatically, or you can
                check
                the URL for issues.
              </flux:text>
            </x-ui.empty-state>
          @else
            <x-ui.empty-state>
              <flux:text variant="subtle" class="text-xs">
                {{ $emptyMessage ?? 'No updates found for this source.' }}
              </flux:text>
            </x-ui.empty-state>
          @endif
        </div>
      @endif
    </x-ui.infinite-scroll>

    @include('livewire.sources.partials.related-sources')

  </x-ui.page.sections>



</x-ui.page>
