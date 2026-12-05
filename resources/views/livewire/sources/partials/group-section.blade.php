@props([
    'title', 
    'description' => null,
    'items', 
    'icon' => 'list', 
    'color' => 'zinc', 
    'count' => 0,
    'isSpotlight' => false,
    'showFilters' => false,
    'headerExtra' => null
])

<div class="">

    {{-- 
    @if(!empty($title) || $showFilters || $headerExtra)
    <div class="flex items-center justify-between gap-3 mb-4 select-none py-2">    
        <div class="flex items-center gap-3">
            @if(!empty($title))
            <div class="flex items-center gap-2">
                <x-dynamic-component :component="'phosphor-' . $icon . '-fill'" class="size-4 text-{{ $color }}-400 hidden" />
                <x-ui.section-header :title="$title" margin-bottom="mb-0" />
                <flux:badge variant="subtle" size="sm">{{ $count }}</flux:badge>
            </div>
            @endif
            
            @if($description)
                <div class="h-4 w-px bg-zinc-800 mx-2 hidden sm:block"></div>
                <flux:text variant="subtle" class="hidden md:block">
                    {{ $description }}
                </flux:text>
            @endif
        </div>

        <div class="flex items-center gap-2">
 

            @if(isset($header))
                {{ $header }}
            @elseif($showFilters)
                
            @elseif($headerExtra)
                {!! $headerExtra !!}
            @endif
        </div>
    </div>
    @endif
    --}}

    <div class="flex flex-col gap-2">
        @if ($items && count($items) > 0)
            @foreach($items as $source)
                <div wire:key="source-row-{{ $isSpotlight ? 'spotlight-' : 'list-' }}{{ $source['id'] ?? $loop->index }}" @class(['infinite-row-enter' => $source['appended'] ?? false])>
                    @include('livewire.sources.list.item', [
                        'source' => $source, 
                        'isSpotlight' => $isSpotlight,
                        'isFirst' => $loop->first,
                        'hideTags' => $hideTags ?? false,
                    ])
                </div>
            @endforeach
        @endif
    </div>
</div>
