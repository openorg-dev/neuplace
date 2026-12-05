@php
    $nonce = app()->bound('csp-nonce') ? app('csp-nonce') : null;
    if ($nonce !== null) {
        \Illuminate\Support\Facades\Vite::useCspNonce($nonce);
    }
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="dark">
    <head>
        <meta charset="utf-8" />
        <meta name="viewport" content="width=device-width, initial-scale=1.0" />
        <title>Page not found — {{ config('app.name', 'Neuplace') }}</title>
        <link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}" />
        @vite(['resources/css/app.css'], 'build')
    </head>
    <body class="min-h-svh bg-zinc-50 text-zinc-900 dark:bg-zinc-950 dark:text-zinc-100 font-sans antialiased selection:bg-zinc-900 selection:text-white dark:selection:bg-white dark:selection:text-zinc-950 flex flex-col items-center justify-center p-6 md:p-10">
        <main class="flex w-full max-w-md flex-col items-center text-center">
            <a href="{{ url('/') }}" class="mb-8 inline-flex items-center justify-center rounded-full focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-zinc-900 dark:focus-visible:ring-white focus-visible:ring-offset-4 focus-visible:ring-offset-zinc-50 dark:focus-visible:ring-offset-zinc-950" aria-label="{{ config('app.name', 'Neuplace') }} home">
                <x-brand.logo-icon containerClass="bg-zinc-900/5 dark:bg-white/5" class="size-8 text-zinc-900 dark:text-white" />
            </a>

            <h1 class="text-2xl sm:text-3xl font-bold tracking-tight text-zinc-900 dark:text-white text-balance">
                Page not found
            </h1>

            <p class="mt-3 text-base leading-relaxed text-zinc-600 dark:text-zinc-300">
                This page doesn't exist or may have moved.
            </p>

            <div class="mt-9 mb-9">
                <a href="{{ url('/') }}" class="inline-flex h-10 items-center justify-center rounded-lg bg-zinc-900 px-5 text-sm font-medium text-white transition-colors hover:bg-zinc-800 focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-zinc-900 focus-visible:ring-offset-2 focus-visible:ring-offset-zinc-50 dark:bg-white dark:text-zinc-900 dark:hover:bg-zinc-200 dark:focus-visible:ring-white dark:focus-visible:ring-offset-zinc-950">
                    Back to Neuplace
                </a>
            </div>

            <div class="w-24 border-t border-zinc-200 dark:border-zinc-800 pt-6">
                <span class="font-mono text-xs tabular-nums text-zinc-500 dark:text-zinc-400">404</span>
            </div>
        </main>
    </body>
</html>
