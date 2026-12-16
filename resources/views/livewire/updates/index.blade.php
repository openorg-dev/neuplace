<div>
  @php
    // UI Configuration (Local to View)
    $forceRead = true;
    $showAvatar = true;
    $showSenderName = true;
  @endphp

  {{-- DOM anchor required for Alpine teleport IntersectionObserver initialization --}}
  <template x-teleport="#desktop-topbar-left"><i hidden></i></template>

    <x-ui.page.sections>

      <x-ui.page.header title="Updates" class="mt-0">
        {{-- <x-slot:primary>
          <x-ui.count-indicator :count="$unreadCount ?? 0" :total="$totalCount ?? 0" reactive />
        </x-slot:primary> --}}
        <x-slot:actions>
          {{-- Live unread count comes from the store; initial value is server-rendered. --}}
          <div class="flex items-center gap-1">
            {{-- Hide "0 unread" when the user has no sources yet; the welcome banner already provides the connect action. --}}
            @if (! auth()->user()->sources()->exists())
            <flux:text variant="subtle" class="mr-2">No sources yet</flux:text>
            @else
            @php
              $weeklyDelta = $unreadWeeklyDelta ?? null;
            @endphp
            @if ($weeklyDelta !== null && $weeklyDelta !== 0)
            @php
              $absDelta = abs($weeklyDelta);
              $trendTitle = $weeklyDelta < 0
                ? "{$absDelta} fewer than last week"
                : "{$absDelta} more than last week";
            @endphp
            <flux:text variant="subtle" class="inline-flex items-center tabular-nums mr-2" title="{{ $trendTitle }}">
              @if ($weeklyDelta < 0)
              <x-phosphor-arrow-down class="size-4 text-emerald-600 dark:text-emerald-400" />
              @else
              <x-phosphor-arrow-up class="size-4" />
              @endif
              <span>{{ $absDelta }}</span>
            </flux:text>
            @endif
            <button type="button" class="flex items-center mr-2 cursor-pointer" aria-label="Unread"
              @click="Livewire.dispatch('ui.stack.push', { type: 'list', context: 'unread', title: 'Unread', icon: 'envelope-simple', url: '{{ route('unread.viewer') }}' })">
              <flux:text variant="subtle" class="tabular-nums">
                <span x-text="$store.sourceState.totalUnread">{{ (int) ($unreadCount ?? 0) }}</span> unread
              </flux:text>
            </button>
            @endif
            <flux:separator vertical class="my-1.5 mr-1" />
            {{-- The home Watchlist can be hidden while empty, so its page needs a way in of its own. --}}
            @if ($this->hasWatchedSources)
            <flux:button variant="ghost" size="sm" square title="Watchlist" aria-label="Watchlist"
              @click="Livewire.dispatch('ui.stack.push', { type: 'list', context: 'watchlist', title: 'Watchlist', url: '{{ route('watchlist.viewer') }}' })">
              <x-phosphor-eye-fill class="size-5" />
            </flux:button>
            @endif
            <flux:button variant="ghost" size="sm" square title="Saved" aria-label="Saved"
              @click="Livewire.dispatch('ui.stack.push', { type: 'list', context: 'saved', title: 'Saved', icon: 'bookmark-simple', url: '{{ route('saved.viewer') }}' })">
              <x-phosphor-bookmark-simple-fill class="size-5" />
            </flux:button>
            <flux:button variant="ghost" size="sm" square title="History" aria-label="History"
              @click="Livewire.dispatch('ui.stack.push', { type: 'list', context: 'recently-read', title: 'Recently Read', icon: 'clock', url: '{{ route('recently-read.viewer') }}' })">
              <x-phosphor-clock-fill class="size-5" />
            </flux:button>
          </div>
        </x-slot:actions>
      </x-ui.page.header>

      <x-ui.infinite-scroll :infinite-scroll-enabled="$infiniteScrollEnabled">

        {{-- 1. Pulse Section (hidden when disabled or in learning period) --}}
        @php
          $user = auth()->user();
          $showsPulse = $user?->showsPulse() ?? true;
          $showsSpotlight = $user?->showsSpotlight() ?? true;
          $spotlightCount = count($spotlight);
          $hideEmptySpotlight = $user?->preferences['dashboard']['hide_empty_spotlight'] ?? false;
          $spotlightLearningEndsAt = $this->spotlightLearningEndsAt;
        @endphp

        @if ($showsPulse && ! $spotlightLearningEndsAt)
          <section class="flex flex-col">
            <x-ui.section-header title="Pulse" />
            <livewire:pulse.pulse-feed />
          </section>
        @endif

        {{-- 2. Spotlight Section (block and poll are omitted when disabled) --}}
        @if ($showsSpotlight)
        @php
          $isSpotlightVisible = $spotlightCount > 0 || ! $hideEmptySpotlight;
        @endphp
        <section wire:poll.{{ $pollingInterval }}s="refreshIntelligenceSummary"
          @class(['flex flex-col' => $isSpotlightVisible, 'hidden' => ! $isSpotlightVisible])
          @if (! $isSpotlightVisible) hidden @endif>

          @if ($isSpotlightVisible)
            <div class="flex item-end gap-4">

              <x-ui.section-header title="Spotlight" />

              <div>
                @if ($spotlightPendingCount > 0)
                  <div
                    class="flex items-center gap-2 px-3 py-1.5 rounded-full bg-amber-500/10 border border-amber-500/20 text-amber-400 text-xs cursor-pointer hover:bg-blue-500/20 transition-all shadow-sm"
                    wire:click="refreshSpotlight">
                    New items available
                    <span class="opacity-60">· Refresh list</span>
                  </div>
                @endif
              </div>

            </div>
          @endif


          {{-- Learning period: initial import signals treat every source as new, so Spotlight stays quiet for the first few days. --}}
          @if ($spotlightLearningEndsAt)
            @if (!$hideEmptySpotlight)
            <div class="w-full flex flex-col opacity-60">
              <x-ui.skeleton.list count="2" />

              <div class="flex flex-col items-center justify-center mt-6 gap-2">
                <flux:text variant="subtle" class="font-mono text-center">
                  {{ __('Getting to know your sources. Spotlight starts :when.', ['when' => $spotlightLearningEndsAt->diffForHumans()]) }}
                </flux:text>
                <button wire:click="hideEmptySpotlight" class="text-xs text-amber-500/80 hover:text-amber-500 underline decoration-amber-500/30 transition-colors cursor-pointer">
                  {{ __('hide for now') }}
                </button>
              </div>
            </div>
            @endif
          @else

          {{-- Empty State (Caught Up) --}}
          @if (!$hideEmptySpotlight && $spotlightCount === 0)
          <x-ui.section-empty :message="__('No personalized recommendations right now.')">
            <button wire:click="hideEmptySpotlight" class="text-xs text-amber-500/80 hover:text-amber-500 underline decoration-amber-500/30 transition-colors cursor-pointer">
              {{ __('hide for now') }}
            </button>
          </x-ui.section-empty>
          @endif

          @if ($spotlightCount > 0)
            @include('livewire.updates.partials.group-section', [
                'title' => '',
                'items' => $spotlight,
                'section' => 'spotlight',
                'showAvatar' => $showAvatar,
                'showSenderName' => $showSenderName,
                'forceRead' => $forceRead,
                'hideOlderHeader' => true,
            ])
          @endif
          @endif
        </section>
        @endif


        @if (count($this->activeTags) >= 2)
          {{-- Desktop shows this in the aside Top topics; currently hidden at all widths (change hidden to lg:hidden to restore below lg). --}}
          <div class="hidden">
            <x-updates.active-tags :tags="$this->activeTags" wire:key="active-tags-strip" />
          </div>
        @endif

        @php
          $hideEmptyWatchlist = auth()->user()?->preferences['dashboard']['hide_empty_watchlist'] ?? false;
        @endphp

        @if((isset($watchlist) && count($watchlist) > 0) || !$hideEmptyWatchlist)
        <section class="flex flex-col">

          <x-ui.section-header title="Watchlist" />

          @if (isset($watchlist) && count($watchlist) > 0)
            <div class="mb-2">
              @include('livewire.updates.partials.group-section', [
                  'title' => '',
                  'items' => $watchlist,
                  'section' => 'watchlist',
                  'showAvatar' => $showAvatar,
                  'showSenderName' => $showSenderName,
                  'forceRead' => $forceRead,
                  'hideOlderHeader' => true,
              ])
            </div>
          @else
            <div class="w-full flex flex-col opacity-60">
              <x-ui.skeleton.list count="2" />

              <div class="flex flex-col items-center justify-center mt-6 gap-2">
                <flux:text variant="subtle" class="font-mono">
                  {{ __('Your watched sources are quiet right now.') }}
                </flux:text>
                <button wire:click="hideEmptyWatchlist" class="text-xs text-amber-500/80 hover:text-amber-500 underline decoration-amber-500/30 transition-colors cursor-pointer">
                  {{ __('hide for now') }}
                </button>
              </div>
            </div>
          @endif

          @if ($this->hasWatchedSources)
            <div class="flex justify-center mt-4">
              <flux:button
                variant="filled"
                @click="$store.stackViewer.push({
                  type: 'list',
                  context: 'watchlist',
                  title: 'Watchlist',
                  url: {{ Js::from(route('watchlist.viewer')) }}
                })"
              >
                More
              </flux:button>
            </div>
          @endif

        </section>
        @endif

        <section class="flex flex-col">

          {{-- Unified Feed Section --}}
          @if (count($groupedUpdates) > 0)
            @include('livewire.updates.partials.group-section', [
                'title' => $this->mainTitle,
                'items' => $groupedUpdates,
                'section' => 'today',
                'showAvatar' => $showAvatar,
                'showSenderName' => $showSenderName,
                'forceRead' => $forceRead,
            ])
          @endif

        </section>

        @if ($hasError)
          <div class="mt-12">
            <div class="bg-red-50 dark:bg-red-900/20 border border-red-200 dark:border-red-800 rounded-lg p-4">
              <div class="flex items-center gap-3">
                <x-phosphor-warning class="size-5 text-red-500" />
                <div>
                  <p class="text-red-800 dark:text-red-200 font-medium">Your feed could not be loaded.</p>
                  <button wire:click="loadData"
                    class="text-red-600 dark:text-red-400 hover:text-red-800 dark:hover:text-red-200 text-sm mt-1">
                    Try again
                  </button>
                </div>
              </div>
            </div>
          </div>
        @elseif (count($spotlight) === 0 && count($groupedUpdates) === 0)
          <div class="mt-12">
            @if ($this->showUnreadOnly)
              <x-ui.all-caught-up-state>
                <flux:text variant="subtle" class="text-xs">
                  No unread updates. Turn off the filter to see everything.
                </flux:text>
              </x-ui.all-caught-up-state>
            @else
              <x-ui.empty-state title="Your feed is empty">
                <flux:text variant="subtle" class="text-xs">
                  There are no updates to show here.
                </flux:text>
              </x-ui.empty-state>
            @endif
          </div>
        @endif

      </x-ui.infinite-scroll>

    </x-ui.page.sections>




  <script @cspNonce>
    window.currentContext = @json($collectionItemType);
    window.currentSourceId = null;
    window.currentSourceSlug = null;

    document.addEventListener('livewire:initialized', () => {
      Alpine.store('sourceState')?.initCounts(@js($initialCounts));
    });
  </script>

</div>
