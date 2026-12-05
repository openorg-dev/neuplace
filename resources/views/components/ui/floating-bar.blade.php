@props(['variant' => 'solid', 'size' => 'default'])

<div {{ $attributes->class([
    'flex items-center rounded-full',
    'gap-2' => $size !== 'xs',
    'gap-0.5' => $size === 'xs',
    'px-2 py-2 md:px-4 md:py-4' => $size === 'default',
    'p-1 min-h-[44px]' => $size === 'sm',
    'px-1 py-0.5 min-h-[28px] text-xs' => $size === 'xs',
    'bg-zinc-800/70 backdrop-blur-3xl' => $variant === 'solid',
    'shadow-2xl' => $variant === 'solid',
]) }}>
    {{ $slot }}
</div>
