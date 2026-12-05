@props([
    'description' => null,
])

<div {{ $attributes->merge(['class' => 'px-4 pt-4 pb-2 md:px-5 md:pt-5 md:pb-2 flex flex-col gap-1']) }}>
    <flux:text size="sm" class="font-semibold text-zinc-500 dark:text-zinc-400 uppercase tracking-wider">
        {{ $slot }}
    </flux:text>
    
    @if($description)
        <flux:text variant="subtle" size="sm">{{ $description }}</flux:text>
    @endif
</div>
