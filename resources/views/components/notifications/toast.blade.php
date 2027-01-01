@props(['toast', 'preview' => false])

@php
  $dismiss = 'show = false; setTimeout(() => { if (window.Alpine) { window.Alpine.store(\'toastCenter\').dismissToast('.json_encode($toast['id']).'); } }, 300)';
  $autoDismiss = $preview ? '' : "setTimeout(() => { {$dismiss} }, 3000)";
@endphp

<x-notifications.card
  :style="$toast['ui_config']['style'] ?? 'info'"
  :icon="$toast['ui_config']['icon'] ?? 'info-fill'"
  id="toast-{{ $toast['id'] }}" x-data="{ show: true }" x-show="show"
  :x-init="$autoDismiss"
  x-transition:enter="transition ease-out duration-300" x-transition:enter-start="opacity-0 -translate-y-3 scale-95"
  x-transition:enter-end="opacity-100 translate-y-0 scale-100" x-transition:leave="transition ease-in duration-300"
  x-transition:leave-start="opacity-100 translate-y-0 scale-100"
  x-transition:leave-end="opacity-0 -translate-y-3 scale-95"
>
  <flux:text class="font-medium">{{ $toast['message'] }}</flux:text>

  <x-slot:trailing>
    <flux:button size="sm" variant="ghost" class="!rounded-full text-white/50 hover:text-white hover:bg-white/10"
      :x-on:click="$dismiss">
      <x-phosphor-x class="size-4" />
    </flux:button>
  </x-slot:trailing>
</x-notifications.card>
