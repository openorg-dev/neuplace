{{-- While the sync notice is up, check again now and then: it must go away even if the completed event never arrives. --}}
<div class="{{ count($alerts) === 0 ? 'hidden' : 'px-4 md:px-32 w-full mx-auto' }}"
  @if (collect($notices)->contains('id', 'sync_on_start_active')) wire:poll.30s="loadNotifications" @endif>
  <!-- 1. Inline Alerts (Formerly Banners) -->
  @if(count($alerts) > 0)
    <div class="space-y-2">
      @foreach ($alerts as $notification)
          @php
            $hasPrimaryAction = !empty($notification['ui_action_type']) && $notification['ui_action_type'] !== 'none';
            $isDismissible = $notification['is_dismissible'] ?? true;
            $hasActions = $hasPrimaryAction || $isDismissible;
            $actionMarkup = '';
            if ($hasPrimaryAction) {
                $plainText = '<span class="hidden md:inline font-semibold">'.htmlspecialchars($notification['action_text']).'</span>';
                if ($notification['ui_action_type'] === 'link') {
                    $actionMarkup = '<a href="'.htmlspecialchars($notification['resolved_action_url']).'" @click.stop="loading = true" class="md:hidden font-bold underline cursor-pointer hover:opacity-80 ml-1">'.htmlspecialchars($notification['action_text']).'</a>' . $plainText;
                } else {
                    $actionMarkup = '<button type="button" @click.stop="loading = true; $wire.handleAction(\''.htmlspecialchars($notification['id']).'\').finally(() => { loading = false })" class="md:hidden font-bold underline cursor-pointer hover:opacity-80 ml-1">'.htmlspecialchars($notification['action_text']).'</button>' . $plainText;
                }
            }

            $dismissMarkup = '';
            if ($isDismissible) {
                $dismissMarkup = '<button type="button" @click.stop="show = false; setTimeout(() => $wire.dismiss(\''.htmlspecialchars((string) $notification['id']).'\'), 300)" class="md:hidden font-bold underline cursor-pointer hover:opacity-80 ml-2">Got it</button>';
            }
            
            $spinnerMarkup = '<span x-cloak x-show="loading" class="md:hidden inline-block align-middle ml-1 text-current opacity-70"><svg class="animate-spin size-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path></svg></span>';

            $msg = $notification['message'];
            $desc = $notification['meta']['description'] ?? null;
            
            if ($hasPrimaryAction) {
                if (str_contains($msg, '{action}')) {
                    $msg = str_replace('{action}', $actionMarkup, $msg);
                } elseif ($desc && str_contains($desc, '{action}')) {
                    $desc = str_replace('{action}', $actionMarkup, $desc);
                } else {
                    if ($desc) {
                        $desc .= ' <span class="md:hidden">' . $actionMarkup . '</span>';
                    } else {
                        $msg .= ' <span class="md:hidden">' . $actionMarkup . '</span>';
                    }
                }
            }

            if ($dismissMarkup) {
                if ($desc) {
                    $desc .= $dismissMarkup;
                } else {
                    $msg .= $dismissMarkup;
                }
            }
            
            if ($desc) {
                $desc .= $spinnerMarkup;
            } else {
                $msg .= $spinnerMarkup;
            }
            
            $mobileClickAction = '';
            if ($hasPrimaryAction) {
                if ($notification['ui_action_type'] === 'link') {
                    $mobileClickAction = "\$wire.dismiss('".addslashes((string)$notification['id'])."').finally(() => { window.location.href='".addslashes($notification['resolved_action_url'])."'; });";
                } else {
                    $mobileClickAction = "\$wire.dismiss('".addslashes((string)$notification['id'])."'); \$wire.handleAction('".addslashes($notification['id'])."').finally(() => { loading = false });";
                }
            } elseif ($isDismissible) {
                $mobileClickAction = "show = false; setTimeout(() => \$wire.dismiss('".addslashes((string)$notification['id'])."'), 300);";
            }
          @endphp
          <div wire:key="alert-{{ $notification['id'] }}" x-data="{ show: true, loading: false }" x-show="show"
            x-transition:enter="transition ease-out duration-300" x-transition:enter-start="opacity-0 -translate-y-2"
            x-transition:enter-end="opacity-100 translate-y-0" x-transition:leave="transition ease-in duration-200"
            x-transition:leave-start="opacity-100 translate-y-0" x-transition:leave-end="opacity-0 -translate-y-2"
            @pageshow.window="loading = false"
            x-on:livewire:navigated.window="loading = false"
            @click="if(window.innerWidth < 768) { loading = true; {!! $mobileClickAction !!} }"
            class="flex flex-1 w-full rounded-full py-3 px-6 lg:pr-4 lg:pl-4 lg:py-3 backdrop-blur-2xl transition-all duration-300 {{ $notification['ui_style_classes'] }} {{ ($hasPrimaryAction || $isDismissible) ? 'cursor-pointer md:cursor-default' : '' }}"
          >
            <div class="flex flex-col md:flex-row items-center justify-between w-full gap-4">

              <div class="flex items-center justify-center md:justify-start w-full md:w-auto gap-3">
                <x-dynamic-component :component="$notification['ui_icon']"
                  class="hidden md:block shrink-0 size-5 animate-blink {{ $notification['ui_icon_text_classes'] }}" />

                <div class="w-full text-center md:text-left">
                  <div class="font-mono text-sm {{ $notification['ui_heading_classes'] }}">
                    <span>{!! $msg !!}</span>
                    @if($desc)
                      <span class="opacity-90 ml-1">{!! $desc !!}</span>
                    @endif
                  </div>
                </div>
              </div>

              @if($hasActions)
            <div class="hidden md:flex items-center justify-end w-full md:w-auto gap-2 mt-2 md:mt-0">
              @if($notification['is_dismissible'] ?? true)
                <flux:button class="rounded-full!"  size="sm" variant="filled"
                  @click="show = false; setTimeout(() => $wire.dismiss({{ json_encode((string) $notification['id']) }}), 300)">
                  Got it
                </flux:button>
              @endif

              @if($notification['ui_action_type'] === 'intent')
                <flux:button class="rounded-full!" size="sm" variant="primary" wire:click="handleAction('{{ $notification['id'] }}')">
                  {{ ucfirst($notification['action_text']) }}
                </flux:button>
              @elseif($notification['ui_action_type'] === 'livewire')
                <flux:button class="rounded-full!" size="sm" variant="primary" wire:click="handleAction('{{ $notification['id'] }}')">
                  {{ ucfirst($notification['action_text']) }}
                </flux:button>
              @elseif($notification['ui_action_type'] === 'link')
                <flux:button class="rounded-full!" size="sm" variant="primary" href="{{ $notification['resolved_action_url'] }}" data-navigate-ignore="true" @click.prevent="$wire.dismiss({{ json_encode((string) $notification['id']) }}).finally(() => { window.location.href = {{ json_encode($notification['resolved_action_url']) }} })">
                  {{ ucfirst($notification['action_text']) }}
                </flux:button>
              @endif
            </div>
            @endif
          </div>
        </div>
      @endforeach
    </div>
  @endif

  <template x-teleport="body">
    {{-- teleport --}}
    <div class="fixed bottom-24 right-4 left-4 md:left-auto md:bottom-4 md:right-4 md:translate-x-0 z-[99999] flex flex-col items-end space-y-2 pointer-events-none sm:w-full sm:max-w-sm">
      @foreach ($notices as $notice)
        <div wire:key="notice-{{ $notice['id'] }}" x-data="{ show: true }" x-show="show"
          x-transition:enter="transition ease-out duration-300" x-transition:enter-start="opacity-0 translate-x-12"
          x-transition:enter-end="opacity-100 translate-x-0" x-transition:leave="transition ease-in duration-200"
          x-transition:leave-start="opacity-100 translate-x-0" x-transition:leave-end="opacity-0 translate-x-12"
          class="pointer-events-auto flex-col w-full rounded-2xl px-4 py-4 shadow-lg backdrop-blur-lg transition-all duration-300 {{ $notice['ui_style_classes'] }}">

          <div class="flex items-start gap-3">
            <x-dynamic-component :component="$notice['ui_icon']" class="shrink-0 size-5 mt-0.5 {{ $notice['ui_icon_text_classes'] }} {{ ($notice['ui_icon'] ?? '') === 'phosphor-arrows-clockwise' ? 'animate-spin-slow' : '' }}" />

            <div>
              <div class="text-sm {{ $notice['ui_heading_classes'] }}">
                <span class="font-semibold">{!! $notice['message'] !!}</span>
                @if(isset($notice['meta']['description']))
                  <span class="opacity-90 ml-1">{!! $notice['meta']['description'] !!}</span>
                @endif
              </div>
            </div>
          </div>

          @php
            $hasNoticeActions = (!empty($notice['ui_action_type']) && $notice['ui_action_type'] !== 'none') || ($notice['is_dismissible'] ?? true);
          @endphp
          @if($hasNoticeActions)
          <div class="flex items-center justify-end gap-2 mt-6 empty:hidden">
            <flux:button size="xs" variant="ghost"
              @click="show = false; setTimeout(() => $wire.dismiss({{ json_encode((string) $notice['id']) }}), 300)">
              Got it
            </flux:button>

            {{-- Standard Action fallback --}}
            @if($notice['ui_action_type'] === 'intent')
              <flux:button size="xs" variant="primary" wire:click="handleAction('{{ $notice['id'] }}')">
                {{ $notice['action_text'] }}
              </flux:button>
            @elseif($notice['ui_action_type'] === 'livewire')
              <flux:button size="xs" variant="primary" wire:click="handleAction('{{ $notice['id'] }}')">
                {{ $notice['action_text'] }}
              </flux:button>
            @elseif($notice['ui_action_type'] === 'link')
              <flux:button size="xs" variant="primary" href="{{ $notice['resolved_action_url'] }}" @click.prevent="$wire.dismiss({{ json_encode((string) $notice['id']) }}).finally(() => { window.location.href = {{ json_encode($notice['resolved_action_url']) }} })">
                {{ $notice['action_text'] }}
              </flux:button>
            @endif
          </div>
          @endif
        </div>
      @endforeach
    </div>
  </template>
</div>