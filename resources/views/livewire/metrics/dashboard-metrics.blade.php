<div wire:poll.60s="loadMetrics" class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4 w-full">
    @php
        $metricIcons = [
            \App\Enums\MetricType::TOTAL_SOURCES->value => [
                'label' => 'Total Intelligence',
                'title' => 'Total Catalog',
                'desc' => 'The complete count of all intelligence sources currently tracked and analyzed by the system.',
                'color' => 'teal'
            ],
            \App\Enums\MetricType::ACTIVE_SOURCES->value => [
                'label' => 'Active Sources',
                'title' => 'Active Feed',
                'desc' => 'Sources that have delivered at least one intelligence update within the last 7 days.',
                'color' => 'blue'
            ],
            \App\Enums\MetricType::NEW_SOURCES->value => [
                'label' => 'New Sources',
                'title' => 'New Integration',
                'desc' => 'Fresh sources that have been successfully integrated and scored within the last 30 days.',
                'color' => 'indigo'
            ],
            \App\Enums\MetricType::UPDATES_RECEIVED->value => [
                'label' => 'Intelligence Units',
                'title' => 'Total Throughput',
                'desc' => 'Cumulative count of all individual information units processed and categorized since system launch.',
                'color' => 'orange'
            ],
        ];

        // Simple helper for SVG path (6 points)
        $generatePath = function($seed) {
            $points = [];
            srand($seed);
            for($i=0; $i<6; $i++) {
                $points[] = rand(15, 35); // Values between 15 and 35 for a nice height
            }
            srand(); // Reset
            $d = "M 0 " . $points[0];
            foreach($points as $idx => $p) {
                if($idx == 0) continue;
                $x = $idx * 20;
                $d .= " L $x $p";
            }
            return $d;
        };
    @endphp

    @foreach ([\App\Enums\MetricType::TOTAL_SOURCES->value, \App\Enums\MetricType::ACTIVE_SOURCES->value, \App\Enums\MetricType::NEW_SOURCES->value, \App\Enums\MetricType::UPDATES_RECEIVED->value] as $index => $type)
        @php 
            $data = $metrics[$type] ?? ['value' => 0, 'change' => 0, 'trend' => 'neutral'];
            $style = $metricIcons[$type] ?? ['label' => 'Metric'];
            $trend = $data['trend'] ?? 'neutral';
            $change = $data['change'] ?? 0;
            $pathData = $generatePath(crc32($type));
            $trendColor = match($trend) {
                'up' => 'zinc',
                'down' => 'zinc',
                default => 'zinc',
            };
        @endphp
        
        <div x-data="{ showInfo: false }" 
             class="relative group space-y-12 bg-zinc-950/50 rounded-2xl border border-white/5 p-8 flex flex-col justify-between overflow-hidden">
            {{-- Header --}}
            <div class="flex items-start justify-between">
                <div class="flex items-center gap-2">
                    <flux:text>
                        {{ $style['label'] }}
                    </flux:text>

                    <button @mouseenter="showInfo = true" @mouseleave="showInfo = false" 
                            class="p-1 hover:bg-white/5 rounded transition-colors group/info">
                        <x-phosphor-info class="size-3.5 text-zinc-600 group-hover/info:text-zinc-300" />
                    </button>

                    <div x-show="showInfo" x-cloak
                         x-transition:enter="transition ease-out duration-200"
                         x-transition:enter-start="opacity-0 translate-y-1"
                         x-transition:enter-end="opacity-100 translate-y-0"
                         class="absolute top-12 left-8 w-48 p-3 bg-zinc-900 border border-white/10 rounded-xl shadow-xl z-50 pointer-events-none">
                        <div class="text-[10px] uppercase font-black tracking-widest text-zinc-500 mb-2">{{ $style['title'] }}</div>
                        <div class="text-[11px] text-zinc-300 leading-relaxed">
                            {{ $style['desc'] }}
                        </div>
                    </div>
                </div>

                <flux:badge size="sm" color="{{ $trendColor }}" class="font-bold flex gap-2">
                    @if($trend === 'up')
                        <x-phosphor-trend-up class="size-3 text-green-400" />
                    @elseif($trend === 'down')
                        <x-phosphor-trend-down class="size-3 text-amber-400" />
                    @endif
                    <span>{{ round($change) }}%</span>
                </flux:badge>
            </div>

            {{-- Body --}}
            <div class="flex items-end justify-between">
                <div class="z-10">
                    <flux:heading size="xxl">{{ number_format($data['value'] ?? 0) }}</flux:heading>
                </div>

                {{-- Sparkline SVG --}}
                <div class="absolute bottom-0 right-0 w-[120px] h-[70px] pointer-events-none opacity-50 pr-4 pb-4">
                    <svg viewBox="0 0 100 40" class="w-full h-full overflow-visible">
                        <defs>
                            <linearGradient id="gradient-{{ $index }}" x1="0" y1="0" x2="0" y2="1">
                                <stop offset="0%" stop-color="#52525b" stop-opacity="0.3" />
                                <stop offset="100%" stop-color="#52525b" stop-opacity="0" />
                            </linearGradient>
                        </defs>
                        {{-- Area --}}
                        <path d="{{ $pathData }} L 100 40 L 0 40 Z" fill="url(#gradient-{{ $index }})" />
                        {{-- Line --}}
                        <path d="{{ $pathData }}" fill="none" stroke="#71717a" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" />
                    </svg>
                </div>
            </div>
        </div>
    @endforeach
</div>