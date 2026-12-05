@props(['activeCount' => 0, 'mutedCount' => 0, 'spotlightCount' => 0])

<div x-cloak x-show="!$store.stackViewer.isOpen" x-transition.opacity
  class="fixed bottom-0 left-[300px] right-0 z-[100] bg-zinc-900/60 backdrop-blur-xl border-t border-white/5 py-1.5 px-6 pointer-events-auto shadow-2xl">
  <div class="flex items-center gap-8 overflow-x-auto no-scrollbar">
    
    {{-- Metric: Spotlight --}}
    <flux:tooltip content="High-signal sources actively in the spotlight." position="top" class="cursor-help">
      <div class="flex items-center gap-2 group">
        <x-phosphor-sparkle-fill class="size-3.5 text-zinc-500 group-hover:text-yellow-500 transition-colors" />
        <div class="flex items-center gap-1.5">
          <span class="text-[11px] font-bold text-zinc-300 tabular-nums leading-none">{{ $spotlightCount }}</span>
          <span class="text-[9px] uppercase font-bold tracking-[0.2em] text-zinc-600 group-hover:text-zinc-500 transition-colors">Spotlight</span>
        </div>
      </div>
    </flux:tooltip>

    {{-- Metric: Active --}}
    <flux:tooltip content="All currently active sources in your directory." position="top" class="cursor-help">
      <div class="flex items-center gap-2 group">
        <x-phosphor-stack-fill class="size-3.5 text-zinc-500 group-hover:text-blue-500 transition-colors" />
        <div class="flex items-center gap-1.5">
          <span class="text-[11px] font-bold text-zinc-300 tabular-nums leading-none">{{ $activeCount }}</span>
          <span class="text-[9px] uppercase font-bold tracking-[0.2em] text-zinc-600 group-hover:text-zinc-500 transition-colors">Active</span>
        </div>
      </div>
    </flux:tooltip>

    {{-- Metric: Muted --}}
    <flux:tooltip content="Sources you have silenced." position="top" class="cursor-help">
      <div class="flex items-center gap-2 group">
        <x-phosphor-eye-slash-fill class="size-3.5 text-zinc-500 group-hover:text-red-500 transition-colors" />
        <div class="flex items-center gap-1.5">
          <span class="text-[11px] font-bold text-zinc-300 tabular-nums leading-none">{{ $mutedCount }}</span>
          <span class="text-[9px] uppercase font-bold tracking-[0.2em] text-zinc-600 group-hover:text-zinc-500 transition-colors">Muted</span>
        </div>
      </div>
    </flux:tooltip>

  </div>
</div>
