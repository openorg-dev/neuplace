<x-layouts.app>
  <div class="w-full">
    <livewire:user-updates :mode="$mode ?? 'updates'" :initialDeepLinkId="$publicId ?? null" :wire:key="'updates-'.($mode ?? 'updates')" />
  </div>
</x-layouts.app>