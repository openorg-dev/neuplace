<div wire:init="loadData" class="space-y-4">
  <div class="px-2 space-y-3">
    {{-- Updates Item --}}
    <div class="flex items-center justify-between p-2 rounded-lg">
      <div class="flex items-center gap-3">
        <div class="size-5 rounded bg-white/5 animate-pulse"></div>
        <div class="h-4 w-16 rounded bg-white/5 animate-pulse"></div>
      </div>
      <div class="flex items-center gap-1">
        <div class="h-3 w-4 rounded bg-white/5 animate-pulse"></div>
        <div class="h-3 w-1 rounded bg-white/5 animate-pulse"></div>
        <div class="h-3 w-4 rounded bg-white/5 animate-pulse"></div>
      </div>
    </div>

    {{-- Sub Items (Saved, Recently Read) --}}
    <div class="ml-3 mt-1 border-l border-white/5 pl-4 space-y-4">
      <div class="flex items-center gap-3">
        <div class="size-4 rounded bg-white/5 animate-pulse"></div>
        <div class="h-3 w-12 rounded bg-white/5 animate-pulse shadow-[0_0_15px_rgba(255,255,255,0.03)]"></div>
      </div>
      <div class="flex items-center gap-3">
        <div class="size-4 rounded bg-white/5 animate-pulse"></div>
        <div class="h-3 w-20 rounded bg-white/5 animate-pulse"></div>
      </div>
    </div>

    {{-- Sources Item --}}
    <div class="flex items-center gap-3 p-2 rounded-lg">
      <div class="size-5 rounded bg-white/5 animate-pulse"></div>
      <div class="h-4 w-14 rounded bg-white/5 animate-pulse"></div>
    </div>

    {{-- Search Item --}}
    <div class="flex items-center justify-between p-2 rounded-lg">
      <div class="flex items-center gap-3">
        <div class="size-5 rounded bg-white/5 animate-pulse"></div>
        <div class="h-4 w-14 rounded bg-white/5 animate-pulse"></div>
      </div>
      <div class="h-4 w-8 rounded border border-white/5 bg-white/5 animate-pulse"></div>
    </div>
  </div>
</div>
