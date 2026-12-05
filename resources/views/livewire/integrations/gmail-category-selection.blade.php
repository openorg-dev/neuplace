<div>
  @if ($isOnboarding)
    <x-ui.settings.card type="onboarding">
      <x-slot:header>Gmail integration</x-slot:header>
      <x-slot:description>Select Gmail categories you want to sync.</x-slot:description>

      @if ($errors->has('categories'))
        <div class="px-6 py-4 bg-red-50 dark:bg-red-900/20 text-sm text-red-500 dark:text-red-400">
          {{ $errors->first('categories') }}
        </div>
      @endif

      <x-ui.settings.row wire:key="row-promotions" :compact="true" class="px-6" title="Promotions">
        <x-slot:action>
          <flux:switch wire:key="switch-promotions" :checked="$promotions" wire:click.stop="$toggle('promotions')" />
        </x-slot:action>
      </x-ui.settings.row>

      <x-ui.settings.row wire:key="row-updates" :compact="true" class="px-6" title="Updates">
        <x-slot:action>
          <flux:switch wire:key="switch-updates" :checked="$category_updates"
            wire:click.stop="$toggle('category_updates')" />
        </x-slot:action>
      </x-ui.settings.row>

      <x-ui.settings.row wire:key="row-social" :compact="true" class="px-6" title="Social">
        <x-slot:action>
          <flux:switch wire:key="switch-social" :checked="$social" wire:click.stop="$toggle('social')" />
        </x-slot:action>
      </x-ui.settings.row>

      <x-slot:footer>
        <div class="flex items-center justify-between">
          <flux:button href="{{ route('home') }}" variant="subtle" wire:navigate>
            Cancel
          </flux:button>

          <div class="flex items-center gap-4">
            <div wire:loading wire:target="save" class="text-sm text-zinc-500">
              Saving...
            </div>

            <flux:button wire:click="save" variant="primary">
              Continue
            </flux:button>
          </div>
        </div>
      </x-slot:footer>
    </x-ui.settings.card>
  @else
    @if ($errors->has('categories'))
      <div
        class="px-4 py-3 bg-red-50 dark:bg-red-900/20 text-sm text-red-500 dark:text-red-400 border-b border-zinc-200 dark:border-zinc-700">
        {{ $errors->first('categories') }}
      </div>
    @endif

    <x-ui.settings.group>
      <x-ui.settings.row wire:key="row-promotions" :compact="false" title="Promotions">
        <x-slot:action>
          <flux:switch wire:key="switch-promotions" :checked="$promotions" wire:click.stop="$toggle('promotions')" />
        </x-slot:action>
      </x-ui.settings.row>

      <x-ui.settings.row wire:key="row-updates" :compact="false" title="Updates">
        <x-slot:action>
          <flux:switch wire:key="switch-updates" :checked="$category_updates"
            wire:click.stop="$toggle('category_updates')" />
        </x-slot:action>
      </x-ui.settings.row>

      <x-ui.settings.row wire:key="row-social" :compact="false" title="Social">
        <x-slot:action>
          <flux:switch wire:key="switch-social" :checked="$social" wire:click.stop="$toggle('social')" />
        </x-slot:action>
      </x-ui.settings.row>
    </x-ui.settings.group>

    @if (session()->has('message'))
      <div
        class="px-4 py-3 mt-4 text-sm text-emerald-600 dark:text-emerald-400 border-t border-zinc-200 dark:border-zinc-700">
        {{ session('message') }}
      </div>
    @endif
  @endif
</div>
