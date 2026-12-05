@props(['summary', 'focusMode' => true])

<div class="flex items-center justify-between border-b border-zinc-800/50 pb-4 mb-8 hidden">
  <div class="flex items-center gap-6">
    {{-- Hot Updates --}}
    <div class="flex items-center gap-2 group cursor-pointer" title="Hot Updates: High engagement activity">
      <div
        class="size-8 rounded-lg bg-orange-500/10 flex items-center justify-center border border-orange-500/20 group-hover:bg-orange-500/20 transition-colors">
        <x-phosphor-flame-fill class="size-4 text-orange-400" />
      </div>

      <flux:text>{{ $summary['hot_count'] ?? 0 }}</flux:text>

    </div>

    {{-- Spiking --}}
    <div class="flex items-center gap-2 group cursor-pointer" title="Sources with sudden activity spikes">
      <div
        class="size-8 rounded-lg bg-yellow-500/10 flex items-center justify-center border border-yellow-500/20 group-hover:bg-yellow-500/20 transition-colors">
        <x-phosphor-lightning-fill class="size-4 text-yellow-400" />
      </div>
      <flux:text> {{ $summary['spiking_sources_count'] ?? 0 }}</flux:text>
    </div>

    {{-- Unread --}}
    <div class="flex items-center gap-2 group cursor-pointer" title="Total unread updates">
      <div
        class="size-8 rounded-lg bg-teal-500/10 flex items-center justify-center border border-teal-500/20 group-hover:bg-teal-500/20 transition-colors">
        <x-phosphor-clock-fill class="size-4 text-teal-400" />
      </div>
      <div>
        {{ $summary['unread_count'] ?? 0 }}
      </div>
    </div>
  </div>



  {{-- Live Status --}}
  @if(isset($summary['last_checked_at']))
    <div x-data="{ open: false }" class="relative">
      <div @mouseenter="open = true" @mouseleave="open = false"
        class="hidden md:flex items-center gap-1.5 px-3 py-1 rounded-full bg-emerald-500/5 border border-emerald-500/10 hover:bg-emerald-500/10 transition-colors cursor-help">
        <div class="size-1.5 rounded-full bg-emerald-500 animate-pulse"></div>
        <span class="text-[10px] text-emerald-500/80 font-bold uppercase tracking-tight">Zeka 2.0 Live</span>
      </div>

      <div x-show="open" x-transition:enter="transition ease-out duration-200"
        x-transition:enter-start="opacity-0 translate-y-1" x-transition:enter-end="opacity-100 translate-y-0"
        class="absolute top-full right-0 mt-2 w-64 p-4 bg-zinc-900 border border-white/10 rounded-2xl shadow-2xl z-50 pointer-events-none">
        <div class="text-[10px] uppercase font-black tracking-widest text-zinc-500 mb-2">Intelligence Engine</div>
        <div class="space-y-2">
          <p class="text-[11px] text-zinc-300 leading-relaxed">
            <span class="text-emerald-400 font-bold">Zeka 2.0</span> is actively scoring your updates.
          </p>
          <ul class="space-y-1.5">
            <li class="flex items-start gap-2 text-[10px] text-zinc-400">
              <div class="size-1 rounded-full bg-emerald-500 mt-1"></div>
              <span>Volume-aware engagement analysis</span>
            </li>
            <li class="flex items-start gap-2 text-[10px] text-zinc-400">
              <div class="size-1 rounded-full bg-emerald-500 mt-1"></div>
              <span>Exponential freshness decay (72h cutoff)</span>
            </li>
            <li class="flex items-start gap-2 text-[10px] text-zinc-400">
              <div class="size-1 rounded-full bg-emerald-500 mt-1"></div>
              <span>Strict activity routing (Hot/Spiking)</span>
            </li>
          </ul>
          <div class="pt-2 border-t border-white/5 flex justify-between items-center">
            <span class="text-[9px] text-zinc-500 italic">Last processed</span>
            <span class="text-[9px] text-emerald-500 font-bold">Just Now</span>
          </div>
        </div>
      </div>
    </div>
  @endif
</div>