@props(['summary'])

<div class="fixed bottom-0 left-[300px] right-0 z-[50] flex justify-start items-center py-2 px-8 bg-zinc-900 backdrop-blur-xl border-t border-white/10 transition-all duration-500 hover:bg-zinc-950/80">
    <div class="flex items-center gap-10 no-scrollbar">

        {{-- 1. Metric: HOT (Horizontal) --}}
        <flux:tooltip content="Spotlighted important updates" position="top" class="cursor-help">
            <div class="flex flex-row items-center gap-4 group transition-all duration-300 opacity-80 hover:opacity-100">
                <flux:text size="xs" class="text-[9px] uppercase font-bold tracking-[0.2em] text-zinc-600 leading-none">Hot</flux:text>
                
                {{-- Visualizer: HD Vertical Activity Pulse --}}
                <div class="flex items-end gap-[1.5px] h-4 px-1 border-x border-white/[0.03]">
                    @foreach (range(1, 10) as $i)
                        @php 
                            $heights = [40, 70, 40, 90, 50, 80, 40, 60, 100, 70];
                            $hasData = ($summary['unread_hot'] ?? 0) > 0;
                            $finalHeight = $hasData ? $heights[$i-1] : 20;
                        @endphp
                        <div class="w-[2.5px] {{ $hasData ? 'bg-violet-500/60 group-hover:bg-violet-400 shadow-[0_0_8px_rgba(139,92,246,0.3)]' : 'bg-zinc-800' }} transition-all duration-500 rounded-sm" style="height: {{ $finalHeight }}%"></div>
                    @endforeach
                </div>

                <flux:text class="font-mono">{{ $summary['unread_hot'] ?? 0 }}</flux:text>
            </div>
        </flux:tooltip>

        {{-- Divider --}}
        <div class="h-4 w-[1px] bg-white/[0.05]"></div>

        {{-- 2. Metric: FOCUS (Horizontal) --}}
        @php
            $signalPercent = $summary['engagement_yield'] ?? 0;
            $activeDots = ceil($signalPercent / 20);
        @endphp
        <flux:tooltip content="Overall relevance score today" position="top" class="cursor-help">
            <div class="flex flex-row items-center gap-4 group transition-all duration-300 opacity-80 hover:opacity-100">
                <flux:text size="xs" class="text-[9px] uppercase font-bold tracking-[0.2em] text-zinc-600 leading-none">Focus</flux:text>
                
                {{-- Visualizer: Dot Matrix (1x5) --}}
                <div class="flex gap-1.5 items-center px-1 border-x border-white/[0.03] h-5">
                    @foreach (range(1, 5) as $i)
                        <div class="size-[4.5px] rounded-full {{ $i <= $activeDots ? 'bg-violet-500 shadow-[0_0_10px_rgba(139,92,246,0.3)]' : 'bg-zinc-600' }} transition-all duration-500"></div>
                    @endforeach
                </div>

                <flux:text class="font-mono">{{ $signalPercent }}%</flux:text>
            </div>
        </flux:tooltip>

        {{-- Divider --}}
        <div class="h-4 w-[1px] bg-white/[0.05]"></div>

        {{-- 3. Metric: UPDATES (Horizontal) --}}
        <flux:tooltip content="Total updates received today" position="top" class="cursor-help">
            <div class="flex flex-row items-center gap-4 group transition-all duration-300 opacity-80 hover:opacity-100">
                <flux:text size="xs" class="text-[9px] uppercase font-bold tracking-[0.2em] text-zinc-600 leading-none">Updates</flux:text>
                
                {{-- Visualizer: Geometric Segmented Flow --}}
                <div class="flex gap-[1.5px] w-16 h-[3.5px] items-center px-1 border-x border-white/[0.03]">
                    @foreach (range(1, 8) as $i)
                        @php
                            $limit = ($summary['volume_24h'] ?? 0) / 15;
                            $isFilled = $i <= $limit;
                        @endphp
                        <div class="flex-1 h-full rounded-sm {{ $isFilled ? 'bg-violet-600/60 shadow-[0_0_6px_rgba(139,92,246,0.3)]' : 'bg-zinc-600' }} transition-all duration-500"></div>
                    @endforeach
                </div>

                <flux:text class="font-mono">{{ $summary['volume_24h'] ?? 0 }}</flux:text>
            </div>
        </flux:tooltip>

        {{-- Divider --}}
        <div class="h-4 w-[1px] bg-white/[0.05]"></div>

        {{-- 4. Metric: ACTIVE (Horizontal) --}}
        <flux:tooltip content="Sources currently active" position="top" class="cursor-help">
            <div class="flex flex-row items-center gap-4 group transition-all duration-300 opacity-80 hover:opacity-100">
                <flux:text size="xs" class="text-[9px] uppercase font-bold tracking-[0.2em] text-zinc-600 leading-none">Active</flux:text>
                
                {{-- Visualizer: Geometric Dots --}}
                <div class="flex gap-1.5 items-center px-1 border-x border-white/[0.03] h-5">
                    @foreach (range(1, 4) as $i)
                        <div class="size-[4.5px] rounded-full {{ ($summary['spiking_sources_count'] ?? 0) >= $i ? 'bg-violet-500 shadow-[0_0_8px_rgba(139,92,246,0.4)]' : 'bg-zinc-600' }} transition-all duration-500"></div>
                    @endforeach
                </div>

                <flux:text class="font-mono">{{ $summary['spiking_sources_count'] ?? 0 }}</flux:text>
            </div>
        </flux:tooltip>

    </div>
</div>