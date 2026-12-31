@props([
    'description' => null,
])

{{-- The one section heading, same for every settings block. --}}
<div {{ $attributes }}>
    <flux:heading size="lg">{{ $slot }}</flux:heading>

    @if($description)
        <flux:text variant="subtle">{{ $description }}</flux:text>
    @endif
</div>
