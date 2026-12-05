@php
    $show = $show ?? 'true';
    $duration = $duration ?? '300ms';
    $leftClass = $leftClass ?? 'lg:left-0';
    $zIndex = $zIndex ?? 'z-40';
    $pointerEvents = $pointerEvents ?? 'pointer-events-none';
@endphp

<div x-cloak x-show="{{ $show }}" x-transition.opacity.duration.{{ $duration }}
    class="fixed inset-y-0 right-0 left-0 {{ $leftClass }} {{ $zIndex }} {{ $pointerEvents }} bg-zinc-950/50 backdrop-blur-2xl transition-opacity">
</div>
