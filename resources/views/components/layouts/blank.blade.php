@props(['title' => null, 'class' => ''])
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="dark {{ $class }}">

<head>
  @include('partials.head')
  <meta name="user-id" content="{{ auth()->id() }}">
</head>

<body class="{{ $class }}">

    <div class="flex w-full flex-col">     
      {{ $slot }}
    </div>

  @if(!request()->hasHeader('X-Livewire-Navigate'))
    @fluxScripts(['nonce' => app('csp-nonce')])
  @endif

</body>

</html>
