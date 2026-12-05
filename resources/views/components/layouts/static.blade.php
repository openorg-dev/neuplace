@props([
    'title' => null,
    'subtitle' => null,
    'icon' => 'megaphone-fill'
])

<x-layouts.app :title="$title">
    <div class="max-w-4xl py-10">
        <header class="mb-10 flex flex-col items-start">
            <div class="inline-flex items-center justify-center size-12 rounded-xl bg-zinc-800 border border-zinc-700/50 shadow-inner mb-4">
                <x-dynamic-component :component="'phosphor-' . $icon" class="size-6 text-teal-400" />
            </div>
            <h1 class="text-3xl font-bold tracking-tight text-white sm:text-4xl">{{ $title }}</h1>
            @if($subtitle)
                <p class="mt-2 text-zinc-400">{{ $subtitle }}</p>
            @endif
        </header>

        <article class="prose prose-invert prose-zinc max-w-none 
                        prose-headings:text-zinc-100 prose-headings:font-bold prose-headings:tracking-tight 
                        prose-a:text-teal-400 prose-a:no-underline hover:prose-a:underline
                        prose-p:text-zinc-300 prose-p:leading-relaxed
                        prose-ul:text-zinc-300 prose-li:my-1
                        prose-strong:text-zinc-100 prose-strong:font-semibold">
            {{ $slot }}
        </article>
    </div>
</x-layouts.app>
