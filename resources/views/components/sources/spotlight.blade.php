<div>

      <div class="flex w-full py-4 border-y border-white/5 mb-4">
      <flux:heading size="xl" class="">Spotlight</flux:heading>
    </div>


  @php
    $flattenedSources = collect($sources)->flatten(1);
    $count = $flattenedSources->count();
    $hasAny = $count > 0;

    // Determine if we should use a fixed grid or a flexible carousel
    // If we have <= 4 items, we align them to the "Source" and "Timing" rails using a grid.
    $useGrid = $count > 0 && $count <= 4;
  @endphp

  @if($hasAny)
    <div class="space-y-6 group/carousel" x-data="{ 
             canScrollLeft: false, 
             canScrollRight: false,
             isCarousel: @js(!$useGrid),
             activeSlide: 0,
             updateScroll() {
               if (!this.isCarousel) return;
               const el = this.$refs.carousel;
               if (!el) return;
               this.canScrollLeft = el.scrollLeft > 5;
               this.canScrollRight = Math.ceil(el.scrollLeft) < (el.scrollWidth - el.clientWidth - 5);

               if (el.firstElementChild) {
                  // Calculate item width including gap (gap-6 = 24px)
                  const itemWidth = el.firstElementChild.offsetWidth + 24;
                  this.activeSlide = Math.round(el.scrollLeft / itemWidth);
               }
             }
           }" x-init="setTimeout(() => updateScroll(), 200)" @resize.window.debounce.100ms="updateScroll()">

      <!-- Unified Header -->
      <div class="flex items-center justify-between">
        <div class="flex items-center gap-2">
          <!-- <flux:heading size="lg" class="tracking-tight">Discover Sources</flux:heading> -->
          <x-phosphor-lightning-fill class="text-amber-400 size-4" />
          <flux:text>High-signal suggestions</flux:text>
        </div>

        <!-- Inline Navigation (Global) -->
        <template x-if="isCarousel">
          <div class="hidden md:flex items-center gap-1 transition-opacity duration-300">
            <flux:button variant="ghost" size="sm" icon="chevron-left" x-bind:disabled="!canScrollLeft"
              @click="$refs.carousel.scrollBy({ left: -400, behavior: 'smooth' })"
              class="size-9 bg-zinc-900/50 backdrop-blur-md shadow-2xl border border-white/5 disabled:opacity-30 disabled:cursor-not-allowed" />
            <flux:button variant="ghost" size="sm" icon="chevron-right" x-bind:disabled="!canScrollRight"
              @click="$refs.carousel.scrollBy({ left: 400, behavior: 'smooth' })"
              class="size-9 bg-zinc-900/50 backdrop-blur-md shadow-2xl border border-white/5 disabled:opacity-30 disabled:cursor-not-allowed" />
          </div>
        </template>
      </div>

      <!-- Unified Carousel/Grid Container -->
      <div class="relative">
        <!-- Right Edge Gradient Fade -->
        <div x-show="canScrollRight" x-transition:enter="transition ease-out duration-300"
          x-transition:enter-start="opacity-0" x-transition:enter-end="opacity-100"
          x-transition:leave="transition ease-in duration-300" x-transition:leave-start="opacity-100"
          x-transition:leave-end="opacity-0"
          class="absolute top-0 right-0 bottom-8 w-32 bg-gradient-to-l from-zinc-900/80 to-transparent z-10 pointer-events-none hidden md:block">
        </div>

        <div x-ref="carousel" @scroll.debounce.50ms="updateScroll()" class="{{ $useGrid
      ? 'grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-6'
      : 'flex overflow-x-auto snap-x scroll-smooth no-scrollbar gap-6 pb-8' 
               }}">
          @foreach($flattenedSources as $spotlight)
              <div class="{{ $useGrid
            ? 'w-full'
            : 'snap-start flex-none w-[300px] md:w-[340px]' 
                   }}">
                @include('livewire.sources.partials.source-spotlight-card', [
                  'spotlight' => $spotlight,
                  'index' => $loop->index
                ])
                </div>
          @endforeach
         </div>
        </div>


      </div>
  @endif
</div>
