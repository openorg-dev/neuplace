@props(['containerClass' => 'bg-white/5 backdrop-blur-xl'])

@if($containerClass !== 'none')
<div class="inline-flex items-center justify-center p-2 rounded-full {{ $containerClass }}">
@endif
  <svg viewBox="6 6 52 52" fill="currentColor" xmlns="http://www.w3.org/2000/svg" {{ $attributes }}>
    <polygon points="52.1,17.1 40.7,23.6 11.9,7 11.9,46.9 23.3,40.4 52.1,57 "/>
  </svg>
@if($containerClass !== 'none')
</div>
@endif