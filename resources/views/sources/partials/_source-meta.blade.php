{{-- sources/partials/source-meta.blade.php --}}
@php
  $source = (object) $source;
  $displayName = $source->display_name ?? $source->source_name;
  $displayDomain = $source->display_domain ?? $source->primary_domain;
  $showDomain = filter_var($showDomain ?? true, FILTER_VALIDATE_BOOLEAN);
@endphp

<div class="flex items-center gap-3">
  <!-- Avatar -->
  <x-avatar :name="$displayName" :domain="$displayDomain" size="md"
    :wire:key="'avatar-' . ($source->id ?? 'unknown')" />

  <!-- Info -->
  <div class="flex-1 min-w-0">
    <div class="flex items-center gap-2">
      <flux:heading class="truncate" size="sm">
        {{ $displayName }}
      </flux:heading>

      @if($editable)
        <button wire:click="editSource({{ $source->id }})" class="text-zinc-400 hover:text-zinc-300">
          {{-- <x-heroicon-o-pencil class="w-4 h-4" /> --}}
        </button>
      @endif
    </div>

    @if ($showDomain)
      <flux:text variant="subtle" class="truncate text-sm">
        {{ $displayDomain }}
      </flux:text>
    @endif
  </div>
</div>