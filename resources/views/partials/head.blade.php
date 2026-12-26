<meta charset="utf-8" />
<meta name="viewport" content="width=device-width, initial-scale=1.0" />
<meta name="csrf-token" content="{{ csrf_token() }}">
@if (auth()->check())
  <meta name="user-timezone" content="{{ auth()->user()->timezone ?? 'UTC' }}">
@endif
<meta name="render-origin" content="{{ config('services.render_domain') }}">
<meta name="reverb-key" content="{{ config('reverb.apps.apps.0.key') }}">
<title>{{ config('app.name', 'Neuplace') }}</title>
<link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}" />
{{-- ---------------------------------------------------------------------------
🧬 STACK VIEWER: DEEP LINK BRIDGE
---------------------------------------------------------------------------
This block passes the stack data to the client side (Alpine.js) to determine
which modal layers should open on initial page load (reload).
Fed from the controller via 'View::share'.
--}}
@if (isset($viewerDeepLinkStack) && !empty($viewerDeepLinkStack))
  <script @cspNonce>
    window.viewerDeepLinkStack = @json($viewerDeepLinkStack);
  </script>
@endif
<script @cspNonce>
  window.__neuplaceShortcuts = @js(config('shortcuts', []));
  window.__neuplaceAsides = @js([
    'asides' => collect(config('asides.asides', []))->map(fn ($a) => [
      'id' => $a['id'],
      'context' => $a['context'],
      'match' => $a['match'],
      'heading' => $a['heading'],
      'label' => $a['label'],
      'hide_when_empty' => (bool) ($a['hide_when_empty'] ?? false),
      'requires' => $a['requires'] ?? null,
    ])->values()->all(),
    'suppressedContexts' => config('asides.suppressed_contexts', []),
  ]);
</script>
@stack('head')
@php
    $isNavigate = request()->hasHeader('X-Livewire-Navigate');
    $nonce = app('csp-nonce');
    if ($nonce !== null && !$isNavigate) {
        \Illuminate\Support\Facades\Vite::useCspNonce($nonce);
    }

    if ($isNavigate) {
        // Prevent Livewire's SupportAutoInjectedAssets from forcefully injecting
        // scripts when it sees @persist or other forced directives during a SPA navigation.
        app(\Livewire\Mechanisms\FrontendAssets\FrontendAssets::class)->hasRenderedScripts = true;
        app(\Livewire\Mechanisms\FrontendAssets\FrontendAssets::class)->hasRenderedStyles = true;
    }
@endphp

@if (!$isNavigate)
    @vite(['resources/js/app.js', 'resources/css/app.css'], 'build') 
    @livewireStyles($nonce ? ['nonce' => $nonce] : [])
    <script src="{{ asset('vendor/livewire/livewire.min.js') }}" @if($nonce) nonce="{{ $nonce }}" @endif data-navigate-track></script>
    @livewireScriptConfig($nonce ? ['nonce' => $nonce] : [])

@endif