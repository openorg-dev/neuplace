<div class="relative w-full min-h-screen" wire:init="loadData">
    {{-- 🦴 Navbar Skeleton (Matches index.blade.php dimensions) --}}
    <div class="w-full flex items-center justify-between border-b border-white/5 py-2 px-8 animate-pulse">
        <div class="mb-4">
            <div class="h-8 w-32 bg-white/5 rounded-lg mt-2"></div>
        </div>
        <div class="flex items-center gap-2 mb-4">
            <div class="h-10 w-24 bg-white/5 rounded-lg"></div>
            <div class="h-10 w-32 bg-white/5 rounded-lg"></div>
        </div>
    </div>

    <div class="px-8 mt-12 pb-12">
        {{-- 🌌 Recently Discovered Skeleton (Matches recently-discovered-sources.blade.php) --}}
        <div class="mb-16">
            <div class="mb-6 flex items-center gap-3 animate-pulse">
                <div class="h-8 w-64 bg-white/5 rounded-lg"></div>
            </div>
            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-2 xl:grid-cols-4 gap-6 mt-6">
                @foreach(range(1, 4) as $i)
                    <div class="h-[96px] bg-white/5 rounded-2xl border border-white/5 animate-pulse"></div>
                @endforeach
            </div>
        </div>

        {{-- 🌌 All Sources Section Skeleton --}}
        <div class="mt-16">
            <div class="flex items-center justify-between gap-3 mb-6 select-none pb-2 animate-pulse">
                <div class="h-8 w-40 bg-zinc-800/40 rounded-lg"></div>
                <div class="flex items-center gap-2">
                    <div class="h-8 w-20 bg-zinc-800/40 rounded-lg"></div>
                    <div class="h-8 w-48 bg-zinc-800/40 rounded-lg"></div>
                </div>
            </div>

            <div class="flex flex-col gap-1">
                @for ($i = 0; $i < 10; $i++)
                    <div class="h-[72px] bg-zinc-800/10 border border-white/5 rounded-xl animate-pulse"></div>
                @endfor
            </div>
        </div>
    </div>
</div>