@if(count($pulseInsights) > 0)
  <div class="flex flex-col gap-2 mt-4 mb-2">
    @foreach($pulseInsights as $insight)
      {{-- Pulse Alert Design --}}
      <div wire:key="pulse-alert-{{ $insight['id'] }}" wire:click="handlePulseAction('{{ $insight['id'] }}', 0)"
        x-data="{ show: false }" x-init="setTimeout(() => show = true, 50)" x-show="show"
        x-transition:enter="transition ease-out duration-500"
        x-transition:enter-start="opacity-0 -translate-y-4"
        x-transition:enter-end="opacity-100 translate-y-0"
        class="group relative flex items-center gap-4 py-4 px-8 rounded-lg bg-blue-500/10 hover:bg-blue-500/15 transition-all duration-300 cursor-pointer select-none">

        {{-- Icon Section --}}
        <div class="p-2 rounded-full bg-blue-500/20 text-blue-300">
          <x-dynamic-component :component="$insight['ui_icon']" class="size-4" />
        </div>

        {{-- Content Section --}}
        <div class="flex-1 min-w-0">
          <div class="flex items-center justify-between">
            <div class="flex items-center gap-4">
              <flux:heading size="lg" class="text-blue-100">
                {{ $insight['message'] }}
              </flux:heading>

              @if(!empty($insight['meta']['description']))
                <flux:text class="mt-1 text-blue-200/70 font-medium">
                  {{ $insight['meta']['description'] }}
                </flux:text>
              @endif
            </div>

            <div class="flex items-center gap-4">
              {{-- Secondary Actions (if any, excluding primary and dismiss) --}}
              @if(!empty($insight['ui_actions']))
                <div class="flex items-center gap-3">
                  @foreach($insight['ui_actions'] as $index => $action)
                    @php
                      $isDismiss = ($action['type'] ?? '') === 'dismiss';
                      $isPrimary = $index === 0;
                    @endphp

                    @if(!$isDismiss && !$isPrimary)
                      <flux:button variant="ghost" size="sm" class="text-blue-200 hover:bg-blue-400/10"
                        wire:click.stop="handlePulseAction('{{ $insight['id'] }}', {{ $index }})">
                        {{ $action['label'] }}
                      </flux:button>
                    @endif
                  @endforeach
                </div>
              @endif

              <flux:button variant="filled" size="xs" wire:click.stop="dismissPulse('{{ $insight['id'] }}')">Dissmiss
              </flux:button>
            </div>
          </div>
        </div>
      </div>
    @endforeach
  </div>
@endif