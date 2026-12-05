<style @cspNonce>
  .cactus-group {
    transform-box: fill-box;
    transform-origin: bottom center;
    animation: cactus-breathe 4s ease-in-out infinite;
  }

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


  @keyframes cactus-breathe {

    0%,
    100% {
      transform: scaleY(1);
    }

    50% {
      transform: scaleY(1.02);
    }
  }

  .sign-post {
    fill: #78350f;
  }

  .sign-board {
    fill: #92400e;
  }
</style>

<div {{ $attributes->merge(['class' => 'all-caught-up-state flex flex-col items-center justify-center py-16']) }}>
  <svg viewBox="0 0 320 200" class="w-72 md:w-80 text-zinc-400 dark:text-zinc-500 fill-current overflow-hidden">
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

    <!-- 🌵🌵 CACTUS PAIR (Breathing) -->
    <g class="cactus-group">
      <!-- Shadow for both -->
      <ellipse cx="230" cy="152" rx="20" ry="3" class="text-zinc-900/10 dark:text-black/20" />

      <!-- Primary Cactus (Right) -->
      <g transform="translate(225, 88)">
        <rect x="2" y="0" width="8" height="8" rx="2" style="fill: url(#cactusGrad)" />
        <rect x="0" y="8" width="12" height="54" rx="3" style="fill: url(#cactusGrad)" />
        <rect x="12" y="28" width="10" height="12" rx="2" style="fill: url(#cactusGrad)" />
        <rect x="16" y="8" width="6" height="20" rx="2" style="fill: url(#cactusGrad)" />
        <rect x="6" y="8" width="3" height="54" class="text-emerald-400 opacity-20" rx="1" />
      </g>

      <!-- Secondary Cactus (Slightly behind/left) -->
      <g transform="translate(205, 110) scale(0.8)">
        <rect x="2" y="0" width="8" height="8" rx="2" style="fill: #065f46" class="opacity-60" />
        <rect x="0" y="8" width="12" height="40" rx="3" style="fill: #065f46" class="opacity-60" />
        <rect x="-10" y="20" width="10" height="8" rx="2" style="fill: #065f46" class="opacity-60" />
        <rect x="-12" y="12" width="6" height="10" rx="2" style="fill: #065f46" class="opacity-60" />
      </g>
    </g>

    <!-- 🪵 WOODEN SIGN (Substantially Enlarged) -->
    <g transform="translate(95, 98)">
      <!-- Post -->
      <rect x="35" y="30" width="6" height="22" class="sign-post" />
      <!-- Board -->
      <rect x="0" y="0" width="76" height="32" rx="1" class="sign-board" />
      <!-- Grain lines -->
      <rect x="4" y="8" width="68" height="2" class="opacity-20 text-yellow-900" />
      <rect x="4" y="16" width="50" height="2" class="opacity-10 text-yellow-900" />
      <rect x="15" y="24" width="55" height="2" class="opacity-20 text-yellow-900" />

      <!-- Text (Pixel-ish, Much Larger) -->
      <text x="38" y="21" text-anchor="middle"
        class="fill-white font-mono text-[10px] font-bold tracking-tight pointer-events-none">All caught up</text>
    </g>

    <!-- 🌪️ MOVING TUMBLEWEED -->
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
      {{ $title ?? "All caught up" }}
    </flux:heading>

    @if(isset($slot) && $slot->isNotEmpty())
      <div class="mt-4">
        {{ $slot }}
      </div>
    @endif
  </div>
</div>