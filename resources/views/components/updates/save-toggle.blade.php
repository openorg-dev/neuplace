@props([
    'id',
    'isSaved' => false,
    'variant' => 'filled',
    'size' => 'sm',
])

<flux:button data-testid="save-toggle"
    x-data="saveToggle({ id: '{{ $id }}', isSaved: {{ $isSaved ? 'true' : 'false' }} })"
    @click.stop="toggle"
    :class="{ 'opacity-60 pointer-events-none': isLoading }"
    class="..."
    size="sm"
    square
    tooltip="Save"
    aria-label="Save"
    :variant="$variant"
>
    <template x-if="isSaved">
        <x-phosphor-bookmark-simple-fill class="size-5 text-amber-500" />
    </template>

    <template x-if="!isSaved">
        <x-phosphor-bookmark-simple class="size-5 text-zinc-300" />
    </template>
</flux:button>