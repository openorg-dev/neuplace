@props([
    'icon' => null,
    // Sub-group heading (e.g. Pinned inside Favorites): smaller and muted.
    'sub' => false,
    // Omit bottom margin when the parent container already provides gap spacing.
    'flush' => false,
])


<div class="flex items-center gap-2 {{ $flush ? '' : ($sub ? 'mb-2' : 'mb-4') }}">

    @if ($icon)
      <x-dynamic-component :component="$icon" class="size-4 shrink-0 text-zinc-300" aria-hidden="true" />
    @endif

    <flux:heading size="{{ $sub ? 'base' : 'lg' }}">{{ $slot }}</flux:heading>

</div>
