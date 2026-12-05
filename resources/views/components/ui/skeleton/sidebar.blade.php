@props(['count' => 3])

<div class="space-y-1">
    @for ($i = 0; $i < $count; $i++)
        <div class="w-full animate-pulse">
            <div class="rounded-full bg-zinc-800/40 py-1.5 px-2 w-fit flex items-center gap-2 sidebar-avatar-anim">
                <div class="size-5 rounded-full bg-zinc-700/40 shrink-0"></div>
                <div class="sidebar-text-transition">
                   <div class="h-3 w-20 bg-zinc-700/40 rounded"></div>
                </div>
            </div>
        </div>
    @endfor
</div>
