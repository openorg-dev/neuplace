@props([
  'stashable' => null,
  'sticky' => null,
])
@php
  $classes = Flux::classes('[grid-area:sidebar]')
    ->add('z-1 flex flex-col gap-4 [:where(&)]:w-[275px] max-lg:pt-20 lg:pt-4 pb-4 px-2 w-[275px]')
  ;

  if ($sticky) {
    $attributes = $attributes->merge([
      'x-bind:style' => '{ position: \'sticky\', top: $el.offsetTop + \'px\', \'max-height\': \'calc(100dvh - \' + $el.offsetTop + \'px)\' }',
      'class' => 'max-h-dvh overflow-y-auto overscroll-contain',
    ]);
  }

  if ($stashable) {
    $attributes = $attributes->merge([
      'x-bind:data-stashed' => '! screenLg',
      'x-resize.document' => 'screenLg = window.innerWidth >= 1025',
    ])->class([
          'lg:z-[300]! data-stashed:start-0! data-stashed:fixed! data-stashed:top-0! data-stashed:min-h-dvh! data-stashed:max-h-dvh!'
        ]);
  }
@endphp

@if ($stashable)
  <flux:sidebar.backdrop />
@endif

<div {{ $attributes->class($classes) }} x-data="{ screenLg: window.innerWidth >= 1025 }" data-flux-sidebar>
    {{ $slot }}
</div>
