<!-- Native Page Actions (Single Instance, Context-Driven) -->
<div class="lg:hidden" x-show="showPageAction && ['sources', 'favorites'].includes(ctx)" x-data="{
    get ctx() { return $store.stackViewer.currentContext },
    get layer() { return $store.stackViewer.activeLayer || {} },
    get isViewerOpen() { return $store.stackViewer && $store.stackViewer.isOpen },
    get showPageAction() {
        // Hide page actions while the source overlay is open
        if (this.layer.source) return false;
        // Hide when the viewer is open in an unrelated context
        if (this.isViewerOpen && !['sources', 'favorites'].includes(this.layer.context)) return false;
        return true;
    }
}" x-cloak>


    {{-- <div class="pointer-events-auto transition-all duration-300"
         x-show="ctx === 'favorites'"
         x-transition:enter="transition ease-out duration-300"
         x-transition:enter-start="opacity-0 -translate-y-2"
         x-transition:enter-end="opacity-100 translate-y-0"
         >
      <x-ui.floating-bar class="flex items-center justify-center !p-1.5">
        <flux:button size="sm" variant="ghost" class="!rounded-full text-zinc-300 hover:text-white hover:bg-zinc-700/50">
          List
        </flux:button>
      </x-ui.floating-bar>
    </div> --}}

</div>
