@props([
    'infiniteScrollEnabled' => true,
    'type' => 'updates',
    // "All items loaded" footer line; disable when another section follows the list.
    'showAllLoaded' => true,
])

@php
  // Fixed compile-time height prevents scroll jump and observer re-triggers between loading/loaded states.
  $footerHeight = $showAllLoaded ? 'h-32' : 'h-16';
@endphp

<div x-data="{
    page: $wire.entangle('page'),
    lastPage: $wire.entangle('lastPage'),
    isLoading: $wire.entangle('isLoading'),
    totalCount: $wire.entangle('totalCount'),

    localIsLoading: false,
    observer: null,

    isCommitting: false,

    loadingStartedAt: null,

    nearBottom: false,
    bottomThreshold: 300,

    _lastTriggerTime: 0,
    _triggerThrottleMs: 1500, // Prevent duplicate triggers on initial load
    _jsIsLoading: false, // Client-side lock independent of Livewire entangle
    _initComplete: false, // Cooldown after init/morph

    /* ---------------------------
     | Intersection Observer
     |---------------------------*/
    initObserver() {
        if (this.observer) this.observer.disconnect();

        if (!this.$refs.loadMoreTrigger) return;

        this.observer = new IntersectionObserver(entries => {
            entries.forEach(entry => {
                if (
                    entry.isIntersecting &&
                    Number(this.page) < Number(this.lastPage) &&
                    !this.localIsLoading &&
                    !(this.isCommitting || false)
                ) {
                    this.triggerLoadMore();
                }
            });
        }, {
            rootMargin: '100px',
            threshold: 0.1
        });

        this.observer.observe(this.$refs.loadMoreTrigger);
    },

    /* ---------------------------
     | Scroll Position Tracking
     |---------------------------*/
    handleScroll(event = null) {
        let scrollY = 0,
            viewportHeight = 0,
            docHeight = 0;

        if (event && event.target && event.target !== document) {
            // Internal scrolling container caught!
            const t = event.target;
            scrollY = t.scrollTop;
            viewportHeight = t.clientHeight;
            docHeight = t.scrollHeight;
        } else {
            // Window scroll fallback
            scrollY = window.scrollY || window.pageYOffset;
            viewportHeight = window.innerHeight;
            docHeight = document.documentElement.scrollHeight;
        }

        this.nearBottom =
            scrollY + viewportHeight >= docHeight - this.bottomThreshold;

        if (
            this.nearBottom &&
            Number(this.page) < Number(this.lastPage) &&
            !this.localIsLoading &&
            !(this.isCommitting || false)
        ) {
            this.triggerLoadMore();
        }
    },

    async triggerLoadMore() {
        const now = Date.now();

        // Guard 1: Cooldown (wait for DOM to settle after init/morph)
        if (!this._initComplete) return;

        // 🛡️ Guard 2: Local & JS loading state
        if (this.localIsLoading || this._jsIsLoading) return;

        // Guard 3: Throttle (prevent concurrent requests)
        if (Date.now() - this._lastTriggerTime < this._triggerThrottleMs) {
            return;
        }

        console.log('[InfiniteScroll] Triggering load more for page:', Number(this.page) + 1);

        this.localIsLoading = true;
        this._jsIsLoading = true;
        this._lastTriggerTime = Date.now();
        this.loadingStartedAt = Date.now();

        try {
            await this.$wire.loadMore();
            console.log('[InfiniteScroll] loadMore() completed successfully');
            this.localIsLoading = false;
            this._jsIsLoading = false;
        } catch (e) {
            console.error('[InfiniteScroll] loadMore() failed:', e);
            this.localIsLoading = false;
            this._jsIsLoading = false;
        }

        this.$dispatch('infinite-scroll-started');
    },

    /* ---------------------------
     | Init
     |---------------------------*/
    init() {
        // Wait for DOM to settle after morph
        setTimeout(() => {
            this._initComplete = true;
            this.handleScroll();
            this.initObserver();
        }, 800);
        // Detect scrollable parent (for StackViewer v2.5 support)
        this._scrollParent = this.$el.closest('.overflow-y-auto') || null;

        /* Unload handler for capturing scroll */
        this._unbindScroll = () => {
            document.removeEventListener('scroll', this._onScroll, true);
        };

        this._onScroll = (e) => this.handleScroll(e);
        document.addEventListener('scroll', this._onScroll, true);

        // ALWAYS initialize a manual check immediately regardless of observer delays
        this.handleScroll();

        /* Deep Diagnostic Hooks (Globally Managed to avoid duplicates) */
        if (!window._infiniteScrollHooksRegistered) {
            window._infiniteScrollHooksRegistered = true;

            Livewire.hook('request', (context) => {
                // Diagnostic hooks kept silent for performance monitoring without console noise
                const respond = context?.respond;
                const succeed = context?.succeed;
                const reqStart = Date.now();

                if (respond) {
                    respond(() => {
                        // console.log('[InfiniteScroll:Request] 📤 Request started');
                    });
                }

                if (succeed) {
                    succeed(() => {
                        // Diagnostic hooks kept silent for performance monitoring without console noise
                    });
                }
            });
        }

        /* Unbind previous listeners to prevent duplicate triggers during morphs */
        if (this._unbindPending) this._unbindPending();
        if (this._unbindLoaded) this._unbindLoaded();
        if (this._unbindError) this._unbindError();
        if (this._unbindSearch) this._unbindSearch();
        this._unbindPending = null;
        this._unbindLoaded = null;

        /* Pending updates arrived */
        this._unbindPending = this.$wire.on('items-pending', (data) => {
            if (this.isCommitting) return; // Ignore incoming items while committing to prevent flicker

            this.localIsLoading = false;
            this._jsIsLoading = false;

            this.$nextTick(() => {
                this.handleScroll();
            });
        });

        /* Updates fully loaded */
        this._unbindLoaded = this.$wire.on('items-loaded', () => {
            this.localIsLoading = false;
            this._jsIsLoading = false;
            this._lastTriggerTime = 0; // 🚀 RESET THROTTLE: Allow immediate next load if still at bottom

            // Short delay for smooth transition
            setTimeout(() => {
                this.isCommitting = false;
            }, 300);

            this.$nextTick(() => {
                this.handleScroll();
                this.initObserver();
            });

            this.$dispatch('infinite-scroll-finished');
        });

        this._unbindError = this.$wire.on('load-error', ({ message }) => {
            console.error('[InfiniteScroll] ❌ load-error received:', message);
            this.localIsLoading = false;
        });

        this._unbindSearch = this.$wire.on('search-updated', () => {
            this.localIsLoading = false;
            this.$nextTick(() => this.initObserver());
        });
        this.$nextTick(() => {
            // ALWAYS initialize a manual check after DOM settles
            this.handleScroll();
            this.initObserver();
        });

        return () => {
            if (this.observer) this.observer.disconnect();
            if (this._unbindPending) this._unbindPending();
            if (this._unbindLoaded) this._unbindLoaded();
            if (this._unbindError) this._unbindError();
            if (this._unbindSearch) this._unbindSearch();
            if (this._unbindScroll) this._unbindScroll();
        };
    },

    async commit() {
        if (this.isCommitting) return;

        this.isCommitting = true;
        await this.$wire.commitPending();
    }
}" x-init="init()"
  x-on:load-error.window="console.warn('Load error:', $event.detail.message)">

  <x-ui.page.sections>
    {{ $slot }}
  </x-ui.page.sections>


  <!-- Footer Slot (height NEVER changes) -->
  <div class="relative {{ $footerHeight }}" x-show="Number($data?.totalCount || 0) > 0">

    <!-- ALL LOADED -->
    {{-- Only the text is hidden; the block and its height stay fixed because
         the IntersectionObserver lives here and height changes cause scroll jumps. --}}
    @if ($showAllLoaded)
      <div x-show="$data?.page >= $data?.lastPage && !$data?.showBanner" x-transition.opacity
        class="absolute inset-0 flex items-center justify-center">
        <flux:text variant="subtle" >
          All items loaded
        </flux:text>
      </div>
    @endif

    <!-- LOADING -->
    <div x-show="$data?.localIsLoading" x-transition.opacity class="absolute inset-0 flex items-center justify-center">
      <x-phosphor-circle-notch-bold class="size-6 text-zinc-400 animate-spin" />
    </div>

    <!-- OBSERVER TRIGGER (invisible but height-safe) -->
    <div x-ref="loadMoreTrigger" class="absolute inset-0"></div>
  </div>

</div>

