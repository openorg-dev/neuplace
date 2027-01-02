@props([
    'style' => 'info', // success, warning, danger; anything else is info
    'icon' => 'info-fill',
    'rich' => false, // more than one line: a description or action buttons
])

{{-- The one surface for toasts and notices. The client-side toast in toast-center.blade.php repeats these classes in Alpine. --}}
<div {{ $attributes->class([
    'flex justify-between space-x-4 pointer-events-auto shadow-xl backdrop-blur-xl border border-white/5 transition-all duration-300 mb-2',
    'min-w-64 min-h-[60px] px-2 py-2 items-center rounded-full' => ! $rich,
    'w-[calc(100vw-2rem)] max-w-sm p-3 pr-5 items-start rounded-[30px]' => $rich,
    'bg-green-400/25 text-green-100' => $style === 'success',
    'bg-amber-400/25 text-amber-100' => $style === 'warning',
    'bg-red-400/25 text-red-100' => $style === 'danger',
    'bg-violet-400/25 text-violet-100' => ! in_array($style, ['success', 'warning', 'danger'], true),
  ]) }}>
  <div @class(['flex space-x-3 min-w-0', 'items-center' => ! $rich, 'items-start' => $rich])>
    <div @class([
      'flex shrink-0 items-center justify-center p-2 rounded-full',
      'bg-green-400/20' => $style === 'success',
      'bg-amber-400/20' => $style === 'warning',
      'bg-red-400/20' => $style === 'danger',
      'bg-violet-400/20' => ! in_array($style, ['success', 'warning', 'danger'], true),
    ])>
      <x-dynamic-component :component="'phosphor-' . $icon" @class([
        'size-5',
        'text-green-400' => $style === 'success',
        'text-amber-400' => $style === 'warning',
        'text-red-400' => $style === 'danger',
        'text-violet-400' => ! in_array($style, ['success', 'warning', 'danger'], true),
      ]) />
    </div>
    <div @class(['min-w-0', 'pt-2' => $rich])>
      {{ $slot }}
    </div>
  </div>

  {{ $trailing ?? '' }}
</div>
