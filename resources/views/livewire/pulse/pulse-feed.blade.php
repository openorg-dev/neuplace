<div>
  @if (count($pulseInsights) > 0)
    <div class="flex flex-col gap-2 w-full">
      @foreach ($pulseInsights as $insight)
        <x-ui.list-card
          density="spacious"
          wire:key="pulse-feed-alert-{{ $insight['id'] }}"
          wire:click="handlePulseAction('{{ $insight['id'] }}', 0)"
          class="md:flex-row md:items-center justify-between gap-4 cursor-pointer select-none"
        >
          <div @class(['flex flex-row items-center flex-1 min-w-0 gap-4 md:gap-6', 'opacity-40' => !empty($insight['is_read'])])>
            {{-- Left: icon (+ short status label on desktop) --}}
            <div class="flex items-center gap-2 shrink-0 md:w-64 min-w-0">
              <flux:avatar circle size="lg" color="primary" class="shrink-0 max-md:size-10">
                <x-dynamic-component :component="$insight['ui_icon']" class="size-5" aria-hidden="true" />
              </flux:avatar>
              @if (!empty($insight['meta']['description']))
                <flux:heading size="sm" class="hidden md:block truncate">
                  {{ rtrim($insight['meta']['description'], '.') }}
                </flux:heading>
              @endif
            </div>

            {{-- Center: title + message on mobile; message only on desktop --}}
            <div class="flex flex-col gap-2 flex-1 min-w-0">
              @if (!empty($insight['meta']['description']))
                <flux:text class="md:hidden truncate text-base font-medium text-white">
                  {{ rtrim($insight['meta']['description'], '.') }}
                </flux:text>
              @endif
              <flux:text>{{ $insight['message'] }}</flux:text>
            </div>

            <flux:button size="sm" variant="ghost" square aria-label="Dismiss" class="md:hidden shrink-0"
              wire:click.stop="handlePulseAction('{{ $insight['id'] }}', -1)">
              <x-phosphor-x class="size-5 text-zinc-500" />
            </flux:button>
          </div>

          {{-- Right: hover actions on desktop; visible on mobile only when extra actions exist. --}}
          {{-- Use invisible (not display:none) so space stays reserved and row height does not jump on hover. --}}
          @php
            $extraActions = collect($insight['ui_actions'] ?? [])
              ->filter(fn ($action, $index) => $index !== 0 && ($action['type'] ?? null) !== 'dismiss');
          @endphp
          <div @class([
            'md:flex md:invisible md:group-hover:visible items-center justify-end gap-2 shrink-0 cursor-default',
            'flex' => $extraActions->isNotEmpty(),
            'hidden' => $extraActions->isEmpty(),
          ])>
            @foreach ($extraActions as $index => $action)
              <flux:button size="sm" variant="ghost"
                wire:click.stop="handlePulseAction('{{ $insight['id'] }}', {{ $index }})">
                {{ $action['label'] }}
              </flux:button>
            @endforeach

            <flux:button size="sm" variant="ghost" square aria-label="Dismiss" class="max-md:hidden"
              wire:click.stop="handlePulseAction('{{ $insight['id'] }}', -1)">
              <x-phosphor-x class="size-5 text-zinc-400" />
            </flux:button>
          </div>
        </x-ui.list-card>
      @endforeach
    </div>
  @else
    <style @cspNonce>
      .pulse-tumbleweed {
        transform-box: fill-box;
        transform-origin: 50% 50%;
        animation: pulse-tumbleweed-move 8s cubic-bezier(.45, .05, .55, .95) infinite;
      }

      @keyframes pulse-tumbleweed-move {
        0% {
          transform: translateX(-24px) rotate(0deg);
        }

        30% {
          transform: translateX(32px) translateY(-2px) rotate(180deg);
        }

        60% {
          transform: translateX(88px) translateY(0) rotate(360deg);
        }

        100% {
          transform: translateX(176px) rotate(540deg);
        }
      }

      .pulse-cactus {
        transform-box: fill-box;
        transform-origin: bottom center;
        animation: pulse-cactus-breathe 4s ease-in-out infinite;
      }

      @keyframes pulse-cactus-breathe {
        0%,
        100% {
          transform: scaleY(1);
        }

        50% {
          transform: scaleY(1.02);
        }
      }

      @media (prefers-reduced-motion: reduce) {
        .pulse-tumbleweed,
        .pulse-cactus {
          animation: none;
        }
      }
    </style>

    <x-ui.list-card variant="outline" :hoverable="false" density="spacious" class="w-full">
      <div class="flex flex-col items-center justify-center gap-2 w-full text-center">
        <svg viewBox="0 0 160 48" class="w-36 md:w-44 h-12 shrink-0 text-zinc-400 dark:text-zinc-500 fill-current overflow-hidden" aria-hidden="true">
          <defs>
            <linearGradient id="pulseCactusGrad" x1="0%" y1="0%" x2="0%" y2="100%">
              <stop offset="0%" style="stop-color:#0d9488" />
              <stop offset="100%" style="stop-color:#0f766e" />
            </linearGradient>
          </defs>

          {{-- ground line --}}
          <path d="M0 41 L24 41 L30 40 L52 41 L92 41 L104 40 L124 41 L160 41" fill="none"
            stroke="currentColor" stroke-width="1" stroke-opacity="0.3" stroke-linecap="round" />

          {{-- ground noise --}}
          <rect x="18" y="44" width="5" height="1.5" rx="0.5" class="opacity-20" />
          <rect x="58" y="45" width="3" height="1.5" rx="0.5" class="opacity-20" />
          <rect x="112" y="44" width="4" height="1.5" rx="0.5" class="opacity-20" />

          {{-- small cactus --}}
          <g class="pulse-cactus">
            <ellipse cx="128" cy="41.5" rx="8" ry="1.5" class="text-zinc-900/10 dark:text-black/20" />
            <g transform="translate(124, 14)">
              <rect x="1" y="0" width="4" height="4" rx="1" style="fill: url(#pulseCactusGrad)" />
              <rect x="0" y="4" width="6" height="23" rx="1.5" style="fill: url(#pulseCactusGrad)" />
              <rect x="-6" y="16" width="5" height="4" rx="1" style="fill: url(#pulseCactusGrad)" />
              <rect x="-6" y="10" width="3" height="6" rx="1" style="fill: url(#pulseCactusGrad)" />
              <rect x="6" y="12" width="5" height="5" rx="1" style="fill: url(#pulseCactusGrad)" />
              <rect x="8" y="4" width="3" height="8" rx="1" style="fill: url(#pulseCactusGrad)" />
            </g>
          </g>

          {{-- rolling tumbleweed --}}
          <g class="pulse-tumbleweed text-teal-600/35 dark:text-teal-500/30">
            <rect x="8.5" y="31.5" width="3" height="3" rx="0.75" />
            <rect x="5.5" y="31.5" width="3" height="3" rx="0.75" />
            <rect x="11.5" y="31.5" width="3" height="3" rx="0.75" />
            <rect x="8.5" y="28.5" width="3" height="3" rx="0.75" />
            <rect x="8.5" y="34.5" width="3" height="3" rx="0.75" />

            <rect x="3" y="31.5" width="3" height="3" rx="0.75" />
            <rect x="14" y="31.5" width="3" height="3" rx="0.75" />
            <rect x="8.5" y="26" width="3" height="3" rx="0.75" />
            <rect x="8.5" y="37" width="3" height="3" rx="0.75" />

            <rect x="5" y="28" width="3" height="3" rx="0.75" />
            <rect x="12" y="28" width="3" height="3" rx="0.75" />
            <rect x="5" y="35" width="3" height="3" rx="0.75" />
            <rect x="12" y="35" width="3" height="3" rx="0.75" />
          </g>
        </svg>

        <flux:text variant="subtle">
          {{ __('Nothing new right now.') }}
        </flux:text>
      </div>
    </x-ui.list-card>
  @endif
</div>
