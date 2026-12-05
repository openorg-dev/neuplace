<style @cspNonce>
  /* Base Retro Styles */
  .terminal-scene {
    display: flex;
    align-items: center;
    justify-content: center;
  }

  .terminal-body {
    font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, "Liberation Mono", "Courier New", monospace;
  }

  /* Animations */
  @keyframes scanline {
    0% {
      transform: translateY(-100%);
    }

    100% {
      transform: translateY(100%);
    }
  }

  @keyframes flicker {
    0% {
      opacity: 0.97;
    }

    5% {
      opacity: 0.9;
    }

    10% {
      opacity: 0.97;
    }

    15% {
      opacity: 0.95;
    }

    25% {
      opacity: 0.96;
    }

    30% {
      opacity: 0.9;
    }

    50% {
      opacity: 0.95;
    }

    70% {
      opacity: 0.9;
    }

    85% {
      opacity: 0.98;
    }

    100% {
      opacity: 0.97;
    }
  }

  @keyframes blink {

    0%,
    100% {
      opacity: 0.1;
    }

    50% {
      opacity: 1;
    }
  }

  /* Classes */
  .crt-screen {
    position: relative;
    overflow: hidden;
    animation: flicker 0.15s infinite;
  }

  .crt-screen::after {
    content: " ";
    display: block;
    position: absolute;
    top: 0;
    left: 0;
    bottom: 0;
    right: 0;
    background: linear-gradient(rgba(18, 16, 16, 0) 50%, rgba(0, 0, 0, 0.1) 50%),
      linear-gradient(90deg, rgba(255, 0, 0, 0.03), rgba(0, 255, 0, 0.01), rgba(0, 0, 255, 0.03));
    z-index: 2;
    background-size: 100% 2px, 3px 100%;
    pointer-events: none;
  }

  .scanline {
    width: 100%;
    height: 100%;
    z-index: 3;
    background: linear-gradient(0deg, rgba(0, 0, 0, 0) 0%, rgba(255, 255, 255, 0.1) 50%, rgba(0, 0, 0, 0) 100%);
    opacity: 0.1;
    position: absolute;
    bottom: 100%;
    animation: scanline 6s linear infinite;
  }

  .blink-dot {
    animation: blink 1.2s infinite;
  }

  .blink-dot:nth-child(2) {
    animation-delay: 0.4s;
  }

  .blink-dot:nth-child(3) {
    animation-delay: 0.8s;
  }

  .dots::after {
    content: '';
    animation: dots 2.4s steps(3, end) infinite;
  }

  @keyframes dots {
    0% {
      content: '';
    }

    33% {
      content: '.';
    }

    66% {
      content: '..';
    }

    100% {
      content: '...';
    }
  }

  @keyframes signal-wave {
    0% {
      transform: scale(0.5);
      opacity: 0.8;
    }

    100% {
      transform: scale(2.5);
      opacity: 0;
    }
  }

  @keyframes pixel-pulse {

    0%,
    100% {
      opacity: 0.4;
    }

    50% {
      opacity: 1;
    }
  }

  .signal-circle {
    transform-origin: center;
    animation: signal-wave 3s cubic-bezier(0.21, 0.61, 0.35, 1) infinite;
  }

  .led-blink {
    animation: pulse 2s cubic-bezier(0.4, 0, 0.6, 1) infinite;
  }

  .group:hover .led-blink {
    animation-duration: 0.5s;
  }
</style>

<x-layouts.auth>
  {{-- <div class="flex items-center justify-center min-h-screen bg-zinc-50 dark:bg-zinc-950 px-6">
    <div class="w-full max-w-lg">
      <div
        class="bg-white dark:bg-zinc-800/30 border border-zinc-700/20 dark:border-zinc-400/10 rounded-xl p-10 shadow-sm relative overflow-hidden min-h-[480px] flex flex-col group">
        <div class="space-y-8 flex-1 flex flex-col">
          <div class="space-y-4">

            <div class="font-mono text-sm leading-relaxed mb-4">
              <p class="sync-text"><span class="text-teal-400">></span> welcome<span class="dots"></span>
              </p>
            </div>

            <flux:heading size="xl" class="text-zinc-900 dark:text-zinc-100 mb-2">
              {{ __('Welcome to Neuplace') }}
            </flux:heading>

            <flux:subheading size="lg" class="text-zinc-600 dark:text-zinc-400 mt-2">
              @if (auth()->user()->google_id)
                {{ __('Enable Gmail sync to start collecting and organizing your information.') }}
              @else
                {{ __('Connect Gmail to start collecting and organizing your information.') }}
              @endif
            </flux:subheading>

            <!-- Animation Area -->

          </div>

          <div class="">

            @if (request()->has('test'))
              <flux:button variant="primary" color="teal" href="{{ route('integrations.gmail', ['test' => 'true']) }}" class="w-full">
                <x-phosphor-google-logo class="size-6 mr-2" />
                @if (auth()->user()->google_id) {{ __('Grant Gmail Permission (Test)') }} @else {{ __('Connect Gmail (Test)') }} @endif
              </flux:button>
            @else
              <flux:button variant="primary" color="teal" href="{{ route('google.connect') }}" class="w-full">
                <x-phosphor-google-logo class="size-6 mr-2" />
                @if (auth()->user()->google_id) {{ __('Grant Gmail Permission') }} @else {{ __('Connect Gmail') }} @endif
              </flux:button>
            @endif





          </div>

          <div class="absolute bottom-10 right-10">
            <flux:button variant="ghost" size="sm" class="opacity-50" href="{{ route('updates.index') }}">Continue without connecting
            </flux:button>
          </div>

        </div>
      </div>
    </div>
  </div> --}}

  <div class="flex flex-col gap-6 ">
    <x-auth.header title="Welcome to Neuplace" class="text-blue-300" :description="auth()->user()->google_id
        ? __('Enable Gmail sync to start collecting and organizing your information.')
        : __('Connect Gmail to start collecting and organizing your information.')" />


    <div class="mt-4 flex justify-center">

      @if (request()->has('test'))
        <flux:button variant="primary" href="{{ route('integrations.gmail', ['test' => 'true']) }}">
          <x-phosphor-google-logo class="size-5" />
          @if (auth()->user()->google_id)
            {{ __('Grant Gmail Permission (Test)') }}
          @else
            {{ __('Connect Gmail (Test)') }}
          @endif
        </flux:button>
      @else
        <flux:button variant="primary"  href="{{ route('google.connect') }}">
          <x-phosphor-google-logo class="size-5" />
          @if (auth()->user()->google_id)
            {{ __('Grant Gmail Permission') }}
          @else
            {{ __('Connect Gmail') }}
          @endif
        </flux:button>
      @endif

    </div>

    <div class="text-center mt-4">
      <flux:button variant="ghost" size="sm" class="opacity-50" href="{{ route('updates.index') }}">Continue
        without connecting
      </flux:button>
    </div>

  </div>
</x-layouts.auth>
