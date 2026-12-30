@props(['containerClass' => 'bg-white/5 backdrop-blur-xl'])

@if($containerClass !== 'none')
<div class="inline-flex items-center justify-center p-2 rounded-full {{ $containerClass }}">
@endif
  <svg viewBox="6 6 52 52" fill="currentColor" xmlns="http://www.w3.org/2000/svg" role="img" aria-label="Neuplace" {{ $attributes }}>
    <polygon points="12,7 40.8,23.63 52,17.16 52,57 23.2,40.37 12,46.84"/>
  </svg>
@if($containerClass !== 'none')
</div>
@endif