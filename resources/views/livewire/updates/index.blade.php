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
          {{-- Mobile: the header links collapse into one "..." menu so the title keeps its room. --}}
          @php
            $headerLinks = [
              ['label' => 'Favorites', 'icon' => 'star', 'context' => 'favorites', 'title' => 'Favorites', 'url' => route('favorites.viewer')],
              ['label' => 'Watchlist', 'icon' => 'eye', 'context' => 'watchlist', 'title' => 'Watchlist', 'url' => route('watchlist.viewer'), 'show' => $this->hasWatchedSources],
              ['label' => 'Saved', 'icon' => 'bookmark-simple', 'context' => 'saved', 'title' => 'Saved', 'url' => route('saved.viewer')],
              ['label' => 'History', 'icon' => 'clock', 'context' => 'recently-read', 'title' => 'Recently Read', 'url' => route('recently-read.viewer')],
            ];
            $hasSources = auth()->user()->sources()->exists();
          @endphp
          <div class="md:hidden">
            <flux:dropdown position="bottom" align="end">
              <flux:button variant="ghost" square title="More" aria-label="More">
                <x-phosphor-dots-three-bold class="size-5" />
              </flux:button>
              <flux:menu>
                @if ($hasSources)
                <flux:menu.item
                  @click="Livewire.dispatch('ui.stack.push', { type: 'list', context: 'unread', title: 'Unread', icon: 'envelope-simple', url: '{{ route('unread.viewer') }}' })">
                  <x-slot:icon><x-phosphor-envelope-simple-fill class="size-5 me-2" data-flux-menu-item-icon /></x-slot:icon>
                  Unread
                </flux:menu.item>
                @endif
                @foreach ($headerLinks as $link)
                  @continue(! ($link['show'] ?? true))
                  <flux:menu.item
                    @click="Livewire.dispatch('ui.stack.push', {{ Js::from(['type' => 'list', 'context' => $link['context'], 'title' => $link['title'], 'icon' => $link['icon'], 'url' => $link['url']]) }})">
                    <x-slot:icon><x-dynamic-component :component="'phosphor-'.$link['icon'].'-fill'" class="size-5 me-2" data-flux-menu-item-icon /></x-slot:icon>
                    {{ $link['label'] }}
                  </flux:menu.item>
                @endforeach
              </flux:menu>
            </flux:dropdown>
          </div>

          {{-- Live unread count comes from the store; initial value is server-rendered. --}}
          <div class="hidden md:flex items-center gap-1">
            {{-- Hide "0 unread" when the user has no sources yet; the welcome banner already provides the connect action. --}}
            @if (! $hasSources)
            <flux:text variant="subtle" class="mr-2">No sources yet</flux:text>
            @else
            <flux:button variant="ghost" size="sm" class="mr-2"
              @click="Livewire.dispatch('ui.stack.push', { type: 'list', context: 'unread', title: 'Unread', icon: 'envelope-simple', url: '{{ route('unread.viewer') }}' })">
              Unread
            </flux:button>
            @endif
            <flux:button variant="ghost" size="sm" square title="Favorites" aria-label="Favorites"
              @click="Livewire.dispatch('ui.stack.push', { type: 'list', context: 'favorites', title: 'Favorites', icon: 'star', url: '{{ route('favorites.viewer') }}' })">
              <x-phosphor-star-fill class="size-5" />
            </flux:button>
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
          $spotlightLearningEndsAt = $this->spotlightLearningEndsAt;
        @endphp

        @if ($showsPulse && ! $spotlightLearningEndsAt)
          <livewire:pulse.pulse-feed />
        @endif

        {{-- 2. Spotlight Section (block and poll are omitted when disabled) --}}
        @if ($showsSpotlight)
        <section wire:poll.{{ $pollingInterval }}s="refreshIntelligenceSummary" class="flex flex-col">

          <div class="flex items-center gap-4 mb-4">

            <x-ui.section-header title="Spotlight" margin-bottom="" />

            @if (! $spotlightLearningEndsAt && $spotlightCount === 0)
              <flux:text variant="subtle">{{ $spotlightInitialCount > 0 ? __('All caught up.') : __('No recommendations yet.') }}</flux:text>
            @endif

            <div>
              @if ($spotlightPendingCount > 0)
                <x-ui.new-items-banner wire:click="refreshSpotlight" />
              @endif
            </div>

          </div>


          {{-- Learning period: initial import signals treat every source as new, so Spotlight stays quiet for the first few days. --}}
          @if ($spotlightLearningEndsAt)
            <div class="w-full flex flex-col opacity-60">
              <x-ui.skeleton.list count="2" />

              <div class="flex flex-col items-center justify-center mt-6 gap-2">
                <flux:text variant="subtle" class="font-mono text-center">
                  {{ __('Getting to know your sources. Spotlight starts :when.', ['when' => $spotlightLearningEndsAt->diffForHumans()]) }}
                </flux:text>
              </div>
            </div>
          @else

          {{-- Empty State (Caught Up / No Recommendations Yet) --}}
          @if ($spotlightCount === 0)
            <x-ui.section-empty />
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

        <section class="flex flex-col">

          @php $watchlistEmpty = ! (isset($watchlist) && count($watchlist) > 0); @endphp
          <div class="flex items-center gap-4 mb-4">
            <x-ui.section-header title="Watchlist" margin-bottom="" />

            @if ($watchlistEmpty)
              <flux:text variant="subtle">{{ __('All caught up.') }}</flux:text>
            @endif
          </div>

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
            <x-ui.section-empty />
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
