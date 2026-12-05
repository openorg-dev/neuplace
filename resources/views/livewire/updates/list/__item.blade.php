<!-- item.blade.php -->
@php
    // Source and userSettings should already be eager loaded
    $source = $update->source;
    $userSettings = $source ? ($source->userSettings ?? collect()) : collect();
@endphp

<div 
  wire:key="update-{{ $update['id'] }}-list-item"
  x-data="updateListItem(
      {{ $update['id'] }},
      {{ $update->read_at ? 'true' : 'false' }},
      @js($forceRead)
  )"
  class="group flex items-center justify-between py-4 px-4 transition-colors border-b border-zinc-400/8"
  :class="{
      'ring-1 ring-zinc-400/50 bg-zinc-600/10': selected,
      'hover:bg-zinc-600/5': !selected,
      'opacity-30': isDeleted,
      'pointer-events-none': isDisabled
  }"
  x-show="!isDeleted"
  x-transition.opacity.duration.300ms
>

  <!-- LEFT SIDE -->
  <div class="flex items-center flex-1">

    <!-- Checkbox -->
    <div class="w-[40px]">
      <flux:checkbox
        x-model="selected"
        x-on:change="
          $wire.dispatch('ui.item.select.toggle', {
            itemType: '{{ $collectionItemType }}',
            id: {{ $update['id'] }},
            checked: !!$event.target.checked
          });
        "
      />
    </div>

    <!-- Clickable Content -->
    <div 
      wire:click="selectListItem({{ $update['id'] }})"
      x-on:click="if (forceRead) markRead()"
      class="flex cursor-pointer items-center gap-2 flex-1"
    >
      <div
        class="flex flex-col gap-3 lg:flex-row lg:items-center flex-1"
        :class="{ 'opacity-50': read && forceRead }"
      >

        @if ($showAvatar || $showSenderName)
          <div class="flex items-center gap-4">

            @if ($showAvatar && $source)
              <x-avatar
                :name="$source->source_name"
                :domain="$source->primary_domain"
                size="sm"
                :wire:key="'avatar-' . $update['id']"
              />
            @endif

            @if ($showSenderName && $source)
              <flux:heading>{{ $source->source_name }}</flux:heading>
            @endif

          </div>
        @endif

        <flux:text>{{ $update['subject'] }}</flux:text>

      </div>
    </div>
  </div>

  <!-- RIGHT SIDE -->
  <div class="flex items-center gap-2">

    <flux:text class="text-xs" variant="subtle">
      {{ \Carbon\Carbon::parse($update[$timestampField])
          ->timezone(auth()->user()->timezone)
          ->diffForHumans() }}
    </flux:text>

    @php
        $hasReminder = in_array($update->id, $activeReminders);
    @endphp
    
    <button 
        wire:click="toggleReminder({{ $update->id }})"
        wire:loading.attr="disabled"
        @class([
            'p-1 rounded transition-colors',
            'text-yellow-500 hover:text-yellow-600' => $hasReminder,
            'text-gray-400 hover:text-gray-600' => !$hasReminder,
        ])
        title="{{ $hasReminder ? 'Remove reminder' : 'Set reminder' }}"
    >
     
        <span wire:loading wire:target="toggleReminder({{ $update->id }})">
            
        </span>
    </button>

  </div>

</div>