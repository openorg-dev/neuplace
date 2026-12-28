<section class="w-full relative">
  <x-ui.settings.card>

      {{-- Send videos to media screen --}}
      <x-ui.settings.row title="Send videos to media screen" description="When on, YouTube videos you open in the reader play on your media screen instead of a new tab. Applies to this browser only.">
        <x-slot:action>
          <div x-data class="flex flex-col">
            <flux:switch
              :checked="false"
              x-bind:checked="$store.mediaScreen.enabled"
              @change="$store.mediaScreen.toggle()"
            />
          </div>
        </x-slot:action>
      </x-ui.settings.row>

      <x-ui.settings.row x-show="$store.mediaScreen.enabled" x-cloak title="Media screen" description="Open this page on the computer or screen where videos should play, then press Start.">
        <x-slot:descriptionSlot>
          <div class="md:hidden mt-2">
            <flux:text variant="subtle">{{ __('Open the media screen on your computer') }}</flux:text>
          </div>
        </x-slot:descriptionSlot>
        <x-slot:action>
          {{-- Show Online badge instead of the open button when a screen is already online. --}}
          <div x-data class="flex items-center gap-2">
            <flux:badge size="sm" color="green" x-show="$store.mediaScreen.enabled && $store.mediaScreen.screenOnline" x-cloak>Online</flux:badge>
            <span class="hidden md:inline-flex">
              <flux:button size="sm" href="{{ route('media.screen') }}" target="_blank" x-show="!($store.mediaScreen.enabled && $store.mediaScreen.screenOnline)">Open media screen</flux:button>
            </span>
            <flux:button size="sm" variant="filled"
              x-data="{ copied: false, timeout: null }"
              @click="
                clearTimeout(timeout);
                navigator.clipboard?.writeText('{{ route('media.screen') }}').then(() => {
                  copied = true;
                  timeout = setTimeout(() => { copied = false; }, 2000);
                }).catch(() => {});
              "
              x-text="copied ? '{{ __('Copied') }}' : '{{ __('Copy link') }}'"
            >Copy link</flux:button>
          </div>
        </x-slot:action>
      </x-ui.settings.row>

  </x-ui.settings.card>
</section>
