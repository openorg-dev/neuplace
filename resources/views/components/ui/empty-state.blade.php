@props(['title' => null])
<style @cspNonce>
  .tumbleweed {
    transform-box: fill-box;
    transform-origin: 50% 50%;
    animation: tumbleweed-move 8s infinite;
    animation-timing-function: cubic-bezier(.45, .05, .55, .95);
  }

  @keyframes tumbleweed-move {
    0% {
      transform: translateX(-40px) rotate(0deg);
    }

    30% {
      transform: translateX(0px) translateY(-2px) rotate(180deg);
    }

    60% {
      transform: translateX(100px) translateY(0) rotate(360deg);
    }

    100% {
      transform: translateX(300px) rotate(540deg);
    }
  }

  @media (prefers-reduced-motion: reduce) {
    .tumbleweed {
      animation: none;
    }
  }

  .cactus {
    transform-box: fill-box;
    transform-origin: bottom center;
    animation: cactus-breathe 4s ease-in-out infinite;
  }

  @keyframes cactus-breathe {

    0%,
    100% {
      transform: scaleY(1);
    }

    50% {
      transform: scaleY(1.02);
    }
  }
</style>

<div {{ $attributes->merge(['class' => 'empty-state flex flex-col items-center justify-center py-16']) }}>
  <svg viewBox="0 0 320 200" class="w-72 md:w-80 text-zinc-400 dark:text-zinc-500 fill-current overflow-visible">
    <defs>
      <linearGradient id="cactusGrad" x1="0%" y1="0%" x2="0%" y2="100%">
        <stop offset="0%" style="stop-color:#0d9488" />
        <stop offset="100%" style="stop-color:#0f766e" />
      </linearGradient>
    </defs>

    <!-- ground line -->
    <path d="M0 151 L35 151 L42 150 L70 151 L120 151 L140 150 L165 151 L210 151 L228 150 L260 151 L320 151" fill="none"
      stroke="currentColor" stroke-width="1" stroke-opacity="0.3" stroke-linecap="round" />

    <!-- ground noise -->
    <rect x="40" y="155" width="6" height="1.5" rx="0.5" class="opacity-20" />
    <rect x="70" y="156" width="4" height="1.5" rx="0.5" class="opacity-20" />
    <rect x="210" y="155" width="5" height="1.5" rx="0.5" class="opacity-20" />
    <rect x="260" y="156" width="3" height="1.5" rx="0.5" class="opacity-20" />

    <!-- small sand bump -->
    <g class="text-zinc-300 dark:text-zinc-700">
      <rect x="140" y="146" width="8" height="4" rx="1" />
      <rect x="148" y="144" width="8" height="6" rx="1" />
      <rect x="156" y="146" width="8" height="4" rx="1" />
    </g>

    <!-- 🌵 CACTUS -->
    <g class="cactus">
      <!-- Shadow -->
      <ellipse cx="230" cy="152" rx="15" ry="3" class="text-zinc-900/10 dark:text-black/20" />

      <g transform="translate(222, 88)">
        <!-- TOP CAP -->
        <rect x="2" y="0" width="8" height="8" rx="2" style="fill: url(#cactusGrad)" />
        <!-- MAIN BODY -->
        <rect x="0" y="8" width="12" height="54" rx="3" style="fill: url(#cactusGrad)" />

        <!-- LEFT ARM -->
        <rect x="-14" y="36" width="10" height="10" rx="2" style="fill: url(#cactusGrad)" />
        <rect x="-12" y="24" width="6" height="12" rx="2" style="fill: url(#cactusGrad)" />

        <!-- RIGHT ARM -->
        <rect x="12" y="28" width="10" height="12" rx="2" style="fill: url(#cactusGrad)" />
        <rect x="16" y="8" width="6" height="20" rx="2" style="fill: url(#cactusGrad)" />

        <!-- SHADING/DETAILS -->
        <rect x="6" y="8" width="3" height="54" class="text-emerald-400 opacity-20" rx="1" />
        <rect x="-10" y="36" width="2" height="10" class="text-emerald-400 opacity-20" rx="1" />
        <rect x="18" y="28" width="2" height="12" class="text-emerald-400 opacity-20" rx="1" />
      </g>
    </g>

    <!-- 🌵 SMALL CACTUS -->
    <g class="opacity-60 text-emerald-600/40 dark:text-emerald-500/30">
      <rect x="120" y="126" width="10" height="24" rx="2" />
      <rect x="130" y="134" width="6" height="8" rx="1" />
      <rect x="132" y="128" width="4" height="6" rx="1" />
      <rect x="122" y="122" width="6" height="6" rx="1" />
    </g>

    <!-- 🌪️ TUMBLEWEED -->
    <g class="tumbleweed text-teal-600/30 dark:text-teal-500/20">
      <rect x="30" y="134" width="4" height="4" rx="1" />
      <rect x="34" y="134" width="4" height="4" rx="1" />
      <rect x="38" y="134" width="4" height="4" rx="1" />
      <rect x="34" y="138" width="4" height="4" rx="1" />
      <rect x="34" y="130" width="4" height="4" rx="1" />

      <rect x="26" y="134" width="4" height="4" rx="1" />
      <rect x="42" y="134" width="4" height="4" rx="1" />
      <rect x="34" y="126" width="4" height="4" rx="1" />
      <rect x="34" y="142" width="4" height="4" rx="1" />

      <rect x="28" y="130" width="4" height="4" rx="1" />
      <rect x="40" y="130" width="4" height="4" rx="1" />
      <rect x="28" y="138" width="4" height="4" rx="1" />
      <rect x="40" y="138" width="4" height="4" rx="1" />
    </g>
  </svg>

  <div class="text-center mt-4">

    <flux:heading size="lg" class="mb-2">
      {{ $title ?? 'Nothing here to see' }}
    </flux:heading>


    @if(isset($slot) && $slot->isNotEmpty())
      <div class="mt-4">
        {{ $slot }}
      </div>
    @endif
  </div>
</div>