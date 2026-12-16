@php
  $hideEmptyPulse = auth()->user()?->preferences['dashboard']['hide_empty_pulse'] ?? false;
  $isPulseVisible = count($pulseInsights) > 0 || ! $hideEmptyPulse;
@endphp
<div @class(['hidden' => ! $isPulseVisible])>

  <section @class(['flex flex-col' => $isPulseVisible, 'hidden' => ! $isPulseVisible]) @if (! $isPulseVisible) hidden @endif>
    @if ($isPulseVisible)
      <x-ui.section-header title="Pulse" />
    @endif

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
  @elseif (! $hideEmptyPulse)
    <x-ui.section-empty :message="$hasRecentActivity ? __('Nothing new.') : __('No personalized recommendations right now.')">
      <button wire:click="hideEmptyPulse" class="text-xs text-amber-500/80 hover:text-amber-500 underline decoration-amber-500/30 transition-colors cursor-pointer">
        {{ __('hide for now') }}
      </button>
    </x-ui.section-empty>
  @endif
  </section>
</div>
