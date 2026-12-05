<div class="w-full flex flex-col ">
  @if (count($sources) > 0)
    <div x-data="{
        page: 0,
        perPage: window.innerWidth < 768 ? 1 : (window.innerWidth < 1024 ? 2 : 4),
        totalCount: {{ count($sources) }},
        get totalPages() { return Math.ceil(this.totalCount / this.perPage) },
        next() {
            if (this.page < this.totalPages - 1) this.page++;
            else this.page = 0; // Loop back to start
        },
        prev() {
            if (this.page > 0) this.page--;
            else this.page = this.totalPages - 1; // Loop to end
        },
        init() {
            window.addEventListener('resize', () => {
                this.perPage = window.innerWidth < 768 ? 1 : (window.innerWidth < 1024 ? 2 : 4);
                if (this.page >= this.totalPages) this.page = Math.max(0, this.totalPages - 1);
            });
        },
        touchStartX: 0,
        touchEndX: 0,
        handleTouchStart(e) {
            this.touchStartX = e.changedTouches[0].screenX;
        },
        handleTouchEnd(e) {
            this.touchEndX = e.changedTouches[0].screenX;
            const threshold = 50;
            if (this.touchStartX - this.touchEndX > threshold) {
                this.next(); // Swipe left
            } else if (this.touchEndX - this.touchStartX > threshold) {
                this.prev(); // Swipe right
            }
        }
    }" class="w-full flex flex-col ">

      <div class="flex gap-4 items-center">

        <div class="flex items-center gap-2 hidden">
          {{-- <x-phosphor-globe-hemisphere-west-fill class="size-5 text-blue-400" /> --}}
          <flux:heading size="lg">Discovery</flux:heading>
        </div>

        
        {{-- <flux:text variant="subtle" class="font-mono">Curated for your workflow</flux:text>
        
         --}}
         <!-- Navigation & Progress -->
        @if (count($sources) > 2)
          <div class="flex items-center justify-center hidden">
            <div class="flex items-center gap-1">
              <template x-for="p in totalPages" :key="p">
                <button @click="page = p - 1" class="group relative py-3 px-1 outline-none focus:outline-none">
                  <!-- Clickable bar -->
                  <div :class="page === p - 1 ? 'w-12 bg-blue-500' : 'w-4 bg-zinc-600 group-hover:bg-zinc-500'"
                    class="h-1.5 rounded-full transition-all duration-500 ease-out"></div>
                </button>
              </template>
            </div>
          </div>
        @endif

      </div>

      <div class="relative touch-pan-y" @touchstart.stop="handleTouchStart" @touchend.stop="handleTouchEnd">

        <!-- Slot-Based Carousel Container -->
        <div class="grid"
             :class="{
                 '!grid-cols-1 !gap-4': perPage === 1,
                 '!grid-cols-2 !gap-4': perPage === 2,
                 '!grid-cols-4 !gap-6': perPage === 4,
                 'grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4 lg:gap-6': false
             }">
          @for ($slot = 0; $slot < 4; $slot++)
            <div class="relative row-start-1"
                 :class="perPage === 4 ? 'col-start-{{ $slot + 1 }}' : (perPage === 2 ? 'col-start-{{ ($slot % 2) + 1 }}' : 'col-start-1')">
              @foreach ($sources as $index => $spotlight)
                @if ($index % 4 == $slot)
                  <div x-show="page === Math.floor({{ $index }} / perPage)" x-transition:enter="transition ease-out duration-500"
                    x-transition:enter-start="opacity-0 scale-95 blur-sm"
                    x-transition:enter-end="opacity-100 scale-100 blur-none"
                    x-transition:leave="transition ease-in duration-300 md:absolute md:inset-0"
                    x-transition:leave-start="opacity-100 scale-100 blur-none"
                    x-transition:leave-end="opacity-0 scale-95 blur-sm" :style="window.innerWidth >= 1024 ? 'transition-delay: {{ $slot * 75 }}ms' : (window.innerWidth >= 768 ? 'transition-delay: {{ ($slot % 2) * 100 }}ms' : '')"
                    class="w-full">
                    @include('livewire.sources.partials.source-spotlight-card', [
                        'spotlight' => $spotlight,
                        'index' => $index,
                    ])
                  </div>
                @endif
              @endforeach
            </div>
          @endfor
        </div>

        <!-- Navigation & Progress -->
        <div x-show="totalPages > 1" class="flex items-center justify-center pt-6" x-cloak>
          <div class="flex items-center gap-1">
            <template x-for="p in totalPages" :key="p">
              <button @click="page = p - 1" class="group relative py-3 px-1 outline-none focus:outline-none">
                <!-- Clickable bar -->
                <div :class="page === p - 1 ? 'w-12 bg-blue-500' : 'w-4 bg-zinc-600 group-hover:bg-zinc-500'"
                  class="h-1.5 rounded-full transition-all duration-500 ease-out"></div>
              </button>
            </template>
          </div>
        </div>
      </div>

    </div>
  @else
    <div class="w-full flex flex-col opacity-60">
      <div class="flex gap-4 items-center mb-4 hidden">
        <flux:heading size="lg">Discovery</flux:heading>
      </div>

      <div class="relative">
        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
          @for ($i = 0; $i < 2; $i++)
            <div class="group relative bg-white/1 rounded-2xl p-4 flex flex-col border border-zinc-200/50 dark:border-white/5">
              <!-- Single Row Skeleton -->
              <div class="flex items-center gap-3 w-full">
                <div class="w-8 h-8 rounded-full bg-zinc-200 dark:bg-zinc-800 animate-pulse"></div>
                <div class="h-4 w-1/3 bg-zinc-200 dark:bg-zinc-800 rounded animate-pulse"></div>
              </div>
            </div>
          @endfor
        </div>
        
        <div class="flex justify-center mt-8">
            <flux:text variant="subtle" class="font-mono">
              {{ __('Updates and insights from your watched sources will be highlighted here.') }}
            </flux:text>
        </div>
      </div>
    </div>
  @endif
</div>
