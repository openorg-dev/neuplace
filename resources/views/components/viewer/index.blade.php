<!-- OUTERMOST LAYER: Alpine Scope -->
<div x-data class="contents">

  <!-- MAIN BACKDROP (bottom-most layer only, closes the root page) -->
  @include('components.viewer.partials._backdrop', [
      'show' => '$store.stackViewer && $store.stackViewer.isOpen',
      'duration' => '300ms',
      'zIndex' => 'z-[190]',
      'pointerEvents' => 'pointer-events-auto',
  ])


  <!-- GLOBAL NAVIGATION & HYDRATION PRELOADER -->
  @include('components.viewer.partials._preloader')

  <!-- PERSISTENT PAGE ASIDES (outside layer loop so they stay put across layer pushes) -->
  @foreach (config('asides.asides', []) as $aside)
    @php
      $asideAttrs = [];
      if (! empty($aside['requires'])) {
          // Topic aside: only shown for the topic whose list has loaded (no flash of the previous topic).
          $asideAttrs = [
              'x-data' => '{ hasItems: false, loadedTopic: null }',
              '@aside-widget-has-items' => "if (\$event.detail.key === '{$aside['id']}') { hasItems = Boolean(\$event.detail.hasItems); loadedTopic = \$event.detail.topic ?? null; }",
              'x-show' => "\$store.stackViewer.activeAside === '{$aside['id']}' && hasItems && loadedTopic === \$store.stackViewer.activeTopic",
          ];
      } elseif ($aside['hide_when_empty'] && $aside['match'] === 'root') {
          $asideAttrs = [
              'x-data' => "{\n      widgetItems: {},\n      setWidgetItems(key, has) {\n        this.widgetItems = { ...this.widgetItems, [key]: Boolean(has) };\n        this.\$store.mobileAside?.setHasItems('{$aside['id']}', this.hasAnyItems);\n      },\n      get hasAnyItems() {\n        return Object.values(this.widgetItems).some(Boolean);\n      }\n    }",
              '@aside-widget-has-items' => 'setWidgetItems($event.detail.key, $event.detail.hasItems)',
              '@aside-widgets-reset' => "widgetItems = {}; \$store.mobileAside?.setHasItems('{$aside['id']}', false)",
              'x-show' => "\$store.stackViewer.activeAside === '{$aside['id']}' && hasAnyItems",
          ];
      } elseif ($aside['hide_when_empty']) {
          $asideAttrs = [
              'x-data' => '{ hasItems: false }',
              '@aside-widget-has-items' => "if (\$event.detail.key === '{$aside['id']}') { hasItems = Boolean(\$event.detail.hasItems); \$store.mobileAside?.setHasItems('{$aside['id']}', hasItems); }",
              'x-show' => "\$store.stackViewer.activeAside === '{$aside['id']}' && hasItems",
          ];
      } else {
          $asideAttrs = [
              'x-show' => "\$store.stackViewer.activeAside === '{$aside['id']}'",
          ];
      }
    @endphp
    <x-ui.aside
      :heading="$aside['heading']"
      :icon="$aside['icon'] ?? null"
      :label="$aside['label']"
      :attributes="new \Illuminate\View\ComponentAttributeBag($asideAttrs)"
      x-cloak
    >
      @if ($aside['component'])
        @livewire($aside['component'], $aside['props'], key('viewer-aside-' . $aside['id']))
      @else
        @include('components.viewer.partials._settings-aside')
      @endif
    </x-ui.aside>
  @endforeach

  <!-- STACK LOOP -->
  <template x-for="(layer, index) in $store.stackViewer.stack" :key="layer.layerKey">

    <template x-if="index > 0">
      <div x-data="{
          touchStartX: 0,
          touchStartY: 0,
          isValidSwipe: false,
          handleTouchStart(e) {
              this.isValidSwipe = false;
              if (e.touches && e.touches.length !== 1) return;
              if (e.target.closest('input, textarea, select')) return;
              this.touchStartX = e.touches[0].clientX;
              this.touchStartY = e.touches[0].clientY;
              this.isValidSwipe = true;
          },
          handleTouchEnd(e) {
              if (!this.isValidSwipe) return;
              this.isValidSwipe = false;
              if (e.target.closest('input, textarea, select')) return;
              if (!e.changedTouches || e.changedTouches.length === 0) return;
              const diffX = e.changedTouches[0].clientX - this.touchStartX;
              const diffY = e.changedTouches[0].clientY - this.touchStartY;
              const minSwipeDistance = 50;
              const maxVerticalDeviation = 40;
              if (Math.abs(diffX) > minSwipeDistance && Math.abs(diffY) < maxVerticalDeviation) {
                  // Disable 'next' (swipe left, diffX < 0)
                  if (diffX > 0) {
                      // 'back' (swipe right, diffX > 0) now always acts as close (pop)
                      if (!$store.stackViewer.isNavigating && !$store.stackViewer.isCooldown) {
                          $store.stackViewer.pop();
                      }
                  }
              }
          },
          handleTouchCancel(e) {
              this.isValidSwipe = false;
          }
      }" x-effect="layer.uniqueKey; if($el) $el.scrollTop = 0; layer.scrolled = false;"
        @touchstart.passive="handleTouchStart($event)" @touchend.passive="handleTouchEnd($event)"
        @touchcancel.passive="handleTouchCancel($event)"
        class="fixed top-0 bottom-0 right-0 left-0 lg:left-[275px] z-[200] flex flex-col transition-all duration-300 ease-in-out origin-right lg:overflow-y-auto overflow-y-hidden lg:overflow-x-visible overflow-x-hidden overscroll-contain no-scrollbar"
        :style="`z-index: ${200 + (index * 10)}; scrollbar-gutter: stable`">



        <div x-data="{
            isClosing: false,
            showModal: false,
            context: $store.stackViewer.currentContext,
        
            init() {
                setTimeout(() => this.showModal = true, 50);
            },
        
            handleMessage(event) {
                if (this.$refs.contentIframe && this.$refs.contentIframe.contentWindow === event.source) {
                    if (event.data?.type === 'iframe-resize') {
                        this.$refs.contentIframe.style.height = event.data.height + 'px';
                        if (typeof layer !== 'undefined' && layer.loading) {
                            layer.loading = false;
                            $store.stackViewer.setNavigating(false);
                        }
                    }
                    // Reader frame's Reconnect Google button: navigate to a fixed route; nothing from the message is used.
                    if (event.data?.type === 'google-reconnect') {
                        window.location.assign(@js(route('google.connect')));
                    }
                    if (event.data?.type === 'media-open') {
                        $store.mediaScreen.send(event.data.videoId);
                    }
                    if (event.data?.type === 'media-links') {
                        $store.mediaScreen.videoItems[layer.publicId] = (event.data?.count ?? 0) > 0;
                    }
                    if (event.data?.type === 'viewer-escape') {
                        this.closeLayer();
                    }
                    if (event.data?.type === 'viewer-swipe') {
                        // Disable 'next' (swipe left)
                        if (event.data.direction === 'right') {
                            // 'back' (swipe right) now always acts as close (pop)
                            if (!$store.stackViewer.isNavigating && !$store.stackViewer.isCooldown) {
                                $store.stackViewer.pop();
                            }
                        }
                    }
                }
            },
        
            closeLayer() {
                this.showModal = false;
                this.isClosing = true;
                setTimeout(() => {
                    $store.stackViewer.pop();
                }, 300);
            },
        
            get transitionClasses() {
                return {
                    // Fade only: no slide or scale.
                    'x-transition:enter': 'transition-opacity ease-out duration-200',
                    'x-transition:enter-start': 'opacity-0',
                    'x-transition:enter-end': 'opacity-100',
                    'x-transition:leave': 'transition-opacity ease-in duration-150',
                    'x-transition:leave-start': 'opacity-100',
                    'x-transition:leave-end': 'opacity-0'
                }
            }
        }" class="pointer-events-auto w-full"
          @message.window="handleMessage($event)"
          :class="window.innerWidth >= 850 ? 'min-h-full' : 'h-full flex flex-col'">

          @include('components.viewer.partials._backdrop', [
              'show' => '!$store.stackViewer.isTopLayer(layer.uniqueKey)',
              'duration' => '500ms',
          ])

          <!-- NAVIGATION LAYER (Next/Prev) - MOVED OUTSIDE MODAL TO PREVENT JUMPING -->

          <!-- MODAL BOX -->
          <div data-testid="viewer-modal" class="relative z-20 w-full flex flex-col transition-all duration-500 ease-out overflow-visible"
              x-show="showModal" x-bind="transitionClasses"
              :class="{
                  'scale-[0.98] opacity-30 translate-y-2 pointer-events-none': index < $store.stackViewer.stack.length -
                      1,
                  'h-full': window.innerWidth < 850
              }">

              @include('components.viewer.partials._styles')

              <div id="viewer-content-wrapper" class="w-full overflow-visible"
                :class="{
                    'opacity-0': $store.stackViewer.isSwapping,
                    'nav-leaving-next': $store.stackViewer.isLeaving && $store.stackViewer.direction === 'next',
                    'nav-leaving-prev': $store.stackViewer.isLeaving && $store.stackViewer.direction === 'prev',
                    'nav-entering-next': $store.stackViewer.isEntering && $store.stackViewer.direction === 'next',
                    'nav-entering-prev': $store.stackViewer.isEntering && $store.stackViewer.direction === 'prev',
                    'is-iframe': layer.type === 'iframe',
                    'lg:flex lg:flex-col lg:items-center': layer.type === 'iframe',
                    'h-full flex flex-col min-h-0': window.innerWidth < 850
                }">


                <template x-if="layer.type === 'iframe'">
                  <!-- MASTHEAD FOR IFRAMES (Dynamic/Alpine) -->
                  <div class="contents" x-bind:key="layer.uniqueKey + '-' + layer.publicId">
                    <div
                      class="grid grid-cols-1 lg:grid-cols-2 w-full max-w-4xl mx-auto flex-shrink-0 max-md:absolute max-md:top-0 max-md:inset-x-0 max-md:z-30 max-md:pointer-events-none">

                      <!-- TOP SECTION: Title and Actions Portal (Stagger 1) -->
                      <div
                        class="nav-stagger-1 col-span-1 lg:col-span-2 order-3 lg:order-1 mt-48 lg:mb-12 lg:pl-8 px-4 mb-4"
                        :class="layer.type === 'iframe' ? 'max-lg:hidden' : ''">

                        <flux:heading x-text="layer.title" size="xxl" class="text-balance" />

                        <div class="flex flex-wrap items-center gap-4 mt-12">

                          <button
                            type="button"
                            @click="$store.stackViewer.push({
                              type: 'list',
                              context: 'sources',
                              title: $store.sourceState.get(layer.sourceId || layer.source?.id).sourceName || layer.source?.name || 'Source',
                              icon: 'circle-stack',
                              url: '/viewer/sources/' + (layer.source?.slug || layer.sourceSlug),
                              sourceSlug: layer.source?.slug || layer.sourceSlug,
                              sourceId: layer.sourceId || layer.source?.id,
                              source: layer.source
                            })"
                            class="flex items-center gap-2 text-left cursor-pointer hover:opacity-80 transition-opacity focus:outline-none rounded-lg min-w-0"
                          >
                            <x-sources.meta variant="inline"
                                name-expr="layer.source?.name" 
                                origin-expr="layer.source?.origin"
                                source-type-expr="layer.source?.source_type"
                                id-expr="layer.source?.id"
                                avatar-url-expr="layer.source?.avatar_url"
                                :inlineAvatar="true"
                                avatarSize="md"
                                size="lg" />
                          </button>


                          <div class="flex items-center gap-1" x-show="layer.formatted_date">
                            <flux:text variant="subtle" x-text="layer.formatted_date" />
                          </div>

                          <div class="ml-auto flex items-center gap-2">
                            <template x-if="layer.source?.tag">
                              <flux:button variant="filled" size="xs" class="!rounded-full cursor-pointer"
                                x-on:click.stop="$store.stackViewer.push({
                                  type: 'list',
                                  title: layer.source.tag.label,
                                  context: 'topics',
                                  topic: layer.source.tag.key,
                                  url: layer.source.tag.url
                                })"><span x-text="layer.source.tag.label"></span></flux:button>
                            </template>
                            {{-- Save precedes source actions because it belongs to the update itself. --}}
                            <x-viewer.copy-link />
                            <flux:button variant="ghost" size="sm" square title="Save" aria-label="Save"
                              @click="$store.stackViewer.toggleSave()">
                              <x-phosphor-bookmark-simple-fill x-show="layer.isSaved" x-cloak
                                class="size-5 text-amber-500" />
                              <x-phosphor-bookmark-simple x-show="!layer.isSaved"
                                class="size-5" />
                            </flux:button>
                            <x-sources.actions
                              source-id-expr="layer.sourceId || layer.source?.id"
                              origin-expr="layer.source?.origin"
                              source-type-expr="layer.source?.source_type"
                              primary-domain-expr="layer.source?.primary_domain || layer.source?.domain"
                              :show-type="false"
                            />
                          </div>

                        </div>

                        <div x-bind:id="'masthead-portal-' + layer.uniqueKey" class="flex items-center gap-2 mt-2"></div>

                      </div>



                      <!-- PATHBAR SECTION (Mobile/Tablet only, below Source Identity) -->
                      {{-- <div
                        class="nav-stagger-2 col-span-1 lg:hidden order-2 mb-4 px-4 py-1 flex items-center justify-start ">
                        <x-viewer.pathbar mode="desktop" fixed />
                      </div> --}}

                    </div>
                  </div>
                </template>



                <div class="nav-stagger-2 relative w-full transition-opacity duration-300 ease-in-out flex-1"
                  {{-- No x-data here: it would scope $refs.contentIframe away from the parent's iframe-resize handler. --}}
                  x-effect="layer.uniqueKey; $el.scrollTop = 0; $el.dataset.lastScrollTop = 0; $store.stackViewer.chromeHidden = false;"
                  @scroll.passive="
                      const top = $el.scrollTop;
                      const delta = top - Number($el.dataset.lastScrollTop || 0);
                      if (top <= 16) { $store.stackViewer.chromeHidden = false; }
                      else if (delta > 12) { $store.stackViewer.chromeHidden = true; }
                      else if (delta < -12) { $store.stackViewer.chromeHidden = false; }
                      if (Math.abs(delta) > 12 || top <= 16) { $el.dataset.lastScrollTop = top; }
                  "
                  :class="{
                      '!opacity-0': layer.loading,
                      'opacity-100 h-auto': !layer.loading,
                      'mt-0 md:mb-32 max-md:mb-0 max-w-4xl mx-auto': layer.type === 'iframe',
                      'max-h-full min-h-0 overflow-y-auto overscroll-contain': window.innerWidth < 850,
                      'pb-32': window.innerWidth < 850 && layer.type !== 'iframe',
                      'pb-0': window.innerWidth < 850 && layer.type === 'iframe'
                  }"> 

                  @include('components.viewer.partials._mobile-header')

                  <!-- EXTERNAL CONTENT (E-MAILS) -->
                  @include('components.viewer.partials._content-iframe')

                  <!-- LATEST FROM THIS SOURCE (fetched after iframe loads) -->
                  <template x-if="layer.type === 'iframe'">
                    <div
                      class="px-4 md:px-0 mt-12"
                      x-data="{
                        loadedKey: null,
                        fetchLatest() {
                          const slug = layer.sourceSlug || layer.source?.slug;
                          if (!slug) return;
                          const url = new URL('/viewer/sources/' + slug + '/latest', window.location.origin);
                          if (layer.id) url.searchParams.set('current_id', layer.id);
                          url.searchParams.set('fragment', '1');
                          fetch(url.toString(), { headers: { 'X-Requested-With': 'XMLHttpRequest' } })
                            .then((res) => res.ok ? res.text() : '')
                            .then((html) => {
                              if (!html || !this.$refs.latestContent) return;
                              const doc = new DOMParser().parseFromString(html, 'text/html');
                              doc.querySelectorAll('script').forEach((s) => s.remove());
                              // Same innerHTML approach as _content-list; no extra init needed.
                              this.$refs.latestContent.innerHTML = doc.body.innerHTML;
                            })
                            .catch(() => {});
                        }
                      }"
                      x-effect="if (!layer.loading && loadedKey !== layer.uniqueKey) { loadedKey = layer.uniqueKey; fetchLatest(); }"
                    >
                      <div x-ref="latestContent" wire:ignore></div>
                    </div>
                  </template>

                  <!-- INTERNAL CONTENT (NATIVE LISTS) -->
                  @include('components.viewer.partials._content-list')
                  
                </div>

              </div>



            </div>

          <!-- SPACER -->
          <div class="h-32"></div>

        </div>
    </template>
  </template>

  @include('components.viewer.partials._media-screen-pill')

  {{-- Mobile aside trigger is disabled for now. --}}
  @if (false)
  <!-- MOBILE ASIDE TRIGGER (below lg only; bottom floating button) -->
  <div
    x-cloak
    x-show="$store.mobileAside && $store.mobileAside.visible"
    x-transition:enter="transition ease-out duration-200"
    x-transition:enter-start="opacity-0 translate-y-2"
    x-transition:enter-end="opacity-100 translate-y-0"
    x-transition:leave="transition ease-in duration-150"
    x-transition:leave-start="opacity-100 translate-y-0"
    x-transition:leave-end="opacity-0 translate-y-2"
    class="pointer-events-none fixed bottom-0 inset-x-0 lg:hidden flex justify-center pb-4"
    {{-- Layers use z-index 200 + index*10; keep trigger above the topmost list. --}}
    {{-- Object syntax required: a string :style overwrites x-show's display:none. --}}
    style="padding-bottom: max(1rem, env(safe-area-inset-bottom));"
    :style="{ zIndex: 205 + $store.stackViewer.stack.length * 10 }"
  >
    <x-ui.floating-bar size="sm" class="pointer-events-auto">
      <flux:button variant="ghost" square aria-label="Browse" @click="$store.mobileAside.open()">
        <x-phosphor-list-fill class="size-5" />
      </flux:button>
    </x-ui.floating-bar>
  </div>
  @endif

  <!-- Fix for iframe swallowing clicks (dropdowns not closing) -->
  <script @cspNonce>
    // Bound once per page load: this script re-runs on every wire:navigate and would stack handlers.
    if (!window._iframeBlurBound) window.addEventListener('blur', window._iframeBlurBound = () => {
      if (document.activeElement && document.activeElement.tagName === 'IFRAME') {
        // Dispatch synthetic events to trigger Alpine's @click.outside handlers
        document.dispatchEvent(new Event('pointerdown', {
          bubbles: true
        }));
        document.dispatchEvent(new Event('mousedown', {
          bubbles: true
        }));
        document.dispatchEvent(new Event('click', {
          bubbles: true
        }));
      }
    });
  </script>
</div>
