@php
    $slowAnimation = $slowAnimation ?? false;
@endphp
<div class="flex flex-col md:flex-row md:items-center justify-between gap-1 mb-2 px-4 py-4 rounded-xl bg-zinc-700/10 animate-pulse relative overflow-hidden"
     @if($slowAnimation) style="animation-duration: 3s;" @endif>
    {{-- Subtle Shimmer Effect --}}
    <div class="absolute inset-0 bg-gradient-to-r from-transparent via-white/[0.01] to-transparent -translate-x-full animate-shimmer scale-y-150"
         @if($slowAnimation) style="animation-duration: 6s;" @endif></div>
    
    <!-- Content: Source Meta + Single Line -->
    <div class="flex items-center flex-1 min-w-0 gap-3">
        <div class="size-8 rounded-full bg-zinc-800/20 shrink-0"></div>
        <div class="h-4 w-1/2 md:w-1/3 bg-zinc-700/20 rounded"></div>
    </div>
</div>
