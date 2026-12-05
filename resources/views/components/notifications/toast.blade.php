@props(['toast', 'preview' => false])

@php
  $style = $toast['ui_config']['style'] ?? 'info';
  $icon = $toast['ui_config']['icon'] ?? 'info-fill';
@endphp

<div id="toast-{{ $toast['id'] }}" x-data="{ show: true }" x-show="show"
  x-init="{{ $preview ? '' : 'setTimeout(() => { show = false; setTimeout(() => { if (window.Alpine) { window.Alpine.store(\'toastCenter\').dismissToast(' . json_encode($toast['id']) . '); } }, 300) }, 3000)' }}"
  x-transition:enter="transition ease-out duration-300" x-transition:enter-start="opacity-0 -translate-y-3 scale-95"
  x-transition:enter-end="opacity-100 translate-y-0 scale-100" x-transition:leave="transition ease-in duration-300"
  x-transition:leave-start="opacity-100 translate-y-0 scale-100"
  x-transition:leave-end="opacity-0 -translate-y-3 scale-95" @class([
    'min-w-64 px-2 py-2 min-h-[60px] rounded-full flex items-center justify-between space-x-4 pointer-events-auto shadow-xl backdrop-blur-xl border border-white/5 transition-all duration-300 mb-2',
    'bg-green-400/25 text-green-100' => $style === 'success',
    'bg-amber-400/25 text-amber-100' => $style === 'warning',
    'bg-red-400/25 text-red-100' => $style === 'danger',
    'bg-violet-400/25 text-violet-100' => !in_array($style, ['success', 'warning', 'danger']),
  ])>
  <div class="flex items-center space-x-3">
    <div @class([
      'flex items-center justify-center p-2 rounded-full',
      'bg-green-400/20' => $style === 'success',
      'bg-amber-400/20' => $style === 'warning',
      'bg-red-400/20' => $style === 'danger',
      'bg-violet-400/20' => !in_array($style, ['success', 'warning', 'danger']),
    ])>
      <x-dynamic-component :component="'phosphor-' . $icon" @class([
        'size-5',
        'text-green-400' => $style === 'success',
        'text-amber-400' => $style === 'warning',
        'text-red-400' => $style === 'danger',
        'text-violet-400' => !in_array($style, ['success', 'warning', 'danger']),
      ]) />
    </div>
    <div>
      <flux:text class="font-medium">{{ $toast['message'] }}</flux:text>
    </div>
  </div>

  <flux:button size="sm" variant="ghost" class="!rounded-full text-white/50 hover:text-white hover:bg-white/10"
    @click="show = false; setTimeout(() => { if (window.Alpine) { window.Alpine.store('toastCenter').dismissToast({{ json_encode($toast['id']) }}); } }, 300)">
    <x-phosphor-x class="size-4" />
  </flux:button>
</div>