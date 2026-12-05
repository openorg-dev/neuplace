@props([
    'title' => null,
    'size' => 'xl',
    'marginBottom' => 'mb-4',
    // Icon component name rendered before the heading (e.g. "phosphor-tag").
    'iconPrefix' => null,
])

@php
    $headingText = $title ? e($title) : $slot;
@endphp

@if(isset($actions))
    <div {{ $attributes->merge(['class' => "w-full flex items-center justify-between {$marginBottom}"]) }}>
        <div class="flex-1 min-w-0">
            <flux:heading size="{{ $size }}" @class(['truncate', 'flex items-center gap-2' => $iconPrefix])>
                @if ($iconPrefix)
                    <x-dynamic-component :component="$iconPrefix" class="size-5 shrink-0 text-zinc-400" />
                    <span class="truncate">{!! $headingText !!}</span>
                @else
                    {!! $headingText !!}
                @endif
            </flux:heading>
        </div>
        <div class="flex items-center shrink-0 ml-4 gap-2">
            {{ $actions }}
        </div>
    </div>
@else
    <flux:heading size="{{ $size }}" :attributes="$attributes->merge(['class' => $marginBottom . ' truncate' . ($iconPrefix ? ' flex items-center gap-2' : '')])">
        @if ($iconPrefix)
            <x-dynamic-component :component="$iconPrefix" class="size-5 shrink-0 text-zinc-400" />
            <span class="truncate">{!! $headingText !!}</span>
        @else
            {!! $headingText !!}
        @endif
    </flux:heading>
@endif
