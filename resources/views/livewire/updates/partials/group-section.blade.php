@props([
    'title',
    'items',
    'viewMode' => 'list',
    'section' => 'all',
    'collectionItemType' => null,
    'forceRead' => false,
    'showAvatar' => true,
    'showSenderName' => true,
    'timestampField' => 'sent_at',
    'placeholder' => 'No updates in this category',
    'hideOlderHeader' => false,
])

<div>
 
  @if(!empty($title) || isset($headerExtra))
    <x-ui.section-header :title="$title ?? null">
      @isset($headerExtra)
        <x-slot:actions>
          {!! $headerExtra !!}
        </x-slot:actions>
      @endisset
    </x-ui.section-header>
  @endif

  
  <div>
    @if ($items && count($items) > 0)
      @if ($viewMode === 'list')
        @include('livewire.updates.list.index', [
            'updates' => $items,
            'section' => $section,
            'collectionItemType' => $collectionItemType,
            'forceRead' => $forceRead,
            'showAvatar' => $showAvatar,
            'showSenderName' => $showSenderName,
            'timestampField' => $timestampField,
            'hideOlderHeader' => $hideOlderHeader,
        ])
      @else
        @include('livewire.updates.grid.index', [
            'updates' => $items,
        ])
      @endif
    @else
      <div class="py-8 rounded-xl flex flex-col items-center justify-center bg-zinc-900/10 gap-4">
        <flux:text>{{ $placeholder }}</flux:text>

        @if ($section && !in_array($section, ['all', 'recent', 'trash', 'saved']))
          <flux:button variant="subtle" size="xs" wire:click="acknowledgeSection('{{ $section }}')"
            class="text-[10px] uppercase tracking-wider">
            Got it, hide this for now
          </flux:button>
        @endif
      </div>
    @endif
  </div>
</div>
