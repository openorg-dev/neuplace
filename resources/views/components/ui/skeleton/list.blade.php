@props(['count' => 3])

<div class="flex flex-col gap-2">
  @for ($i = 0; $i < $count; $i++)
    <div class="group relative bg-white/1 rounded-2xl p-4 flex flex-col border border-zinc-200/50 dark:border-white/5">
      <div class="flex items-center gap-3 w-full">
        <div class="w-8 h-8 rounded-full bg-zinc-200 dark:bg-zinc-800 animate-pulse"></div>
        <div class="h-4 w-1/3 bg-zinc-200 dark:bg-zinc-800 rounded animate-pulse"></div>
      </div>
    </div>
  @endfor
</div>
