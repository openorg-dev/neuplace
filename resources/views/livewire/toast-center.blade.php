{{-- Below lg: above the bottom pill, and clear of the centred main nav. --}}
<div class="fixed bottom-24 left-1/2 -translate-x-1/2 lg:bottom-auto lg:top-4 lg:right-4 lg:left-auto lg:translate-x-0 z-[10000] flex flex-col items-center lg:items-end space-y-2 pointer-events-none"
  x-data @toast-created.window="$store.toastCenter.addToast($event.detail.notification)">

  {{-- Notices from notification-center.blade.php are teleported here. --}}
  <div id="notice-stack" wire:ignore class="contents"></div>

  <!-- Server-rendered active toasts (from Echo / Initial Load) -->
  @foreach ($toasts as $toast)
    <x-notifications.toast :toast="$toast" />
  @endforeach

  <!-- Client-side instant toasts (from Livewire local actions & UI-first show()) -->
  <div wire:ignore class="contents">
    <template x-for="toast in $store.toastCenter.dynamicToasts" :key="toast.id">
      <div class="contents">
        <template x-if="toast.html">
          <div class="contents" x-html="toast.html"></div>
        </template>
        <template x-if="!toast.html">
          <div x-data="{ show: true }" x-show="show"
            x-init="setTimeout(() => { show = false; setTimeout(() => $store.toastCenter.dismissToast(toast.id), 300) }, 3000)"
            x-transition:enter="transition ease-out duration-300"
            x-transition:enter-start="opacity-0 -translate-y-3 scale-95"
            x-transition:enter-end="opacity-100 translate-y-0 scale-100"
            x-transition:leave="transition ease-in duration-300"
            x-transition:leave-start="opacity-100 translate-y-0 scale-100"
            x-transition:leave-end="opacity-0 -translate-y-3 scale-95"
            :class="{
              'bg-green-400/25 text-green-100': toast.style === 'success',
              'bg-amber-400/25 text-amber-100': toast.style === 'warning',
              'bg-red-400/25 text-red-100': toast.style === 'danger',
              'bg-violet-400/25 text-violet-100': !['success', 'warning', 'danger'].includes(toast.style),
            }"
            class="min-w-64 px-2 py-2 min-h-[60px] rounded-full flex items-center justify-between space-x-4 pointer-events-auto shadow-xl backdrop-blur-xl border border-white/5 transition-all duration-300 mb-2">
            <div class="flex items-center space-x-3">
              <div
                :class="{
                  'bg-green-400/20': toast.style === 'success',
                  'bg-amber-400/20': toast.style === 'warning',
                  'bg-red-400/20': toast.style === 'danger',
                  'bg-violet-400/20': !['success', 'warning', 'danger'].includes(toast.style),
                }"
                class="flex items-center justify-center p-2 rounded-full">
                <x-phosphor-check-circle-fill x-show="toast.style === 'success'" class="size-5 text-green-400" />
                <x-phosphor-warning-fill x-show="toast.style === 'warning'" class="size-5 text-amber-400" />
                <x-phosphor-x-circle-fill x-show="toast.style === 'danger'" class="size-5 text-red-400" />
                <x-phosphor-info-fill x-show="!['success', 'warning', 'danger'].includes(toast.style)" class="size-5 text-violet-400" />
              </div>
              <div>
                <flux:text class="font-medium" x-text="toast.message"></flux:text>
              </div>
            </div>

            <flux:button size="sm" variant="ghost" class="!rounded-full text-white/50 hover:text-white hover:bg-white/10"
              @click="show = false; setTimeout(() => $store.toastCenter.dismissToast(toast.id), 300)">
              <x-phosphor-x class="size-4" />
            </flux:button>
          </div>
        </template>
      </div>
    </template>
  </div>
</div>