@if(request()->has('fragment') || request()->ajax() || request()->header('X-Requested-With') === 'XMLHttpRequest')
  <div class="w-full">
    <div class="">
      {{ $slot }}
    </div>
  </div>
@else
  <x-layouts.blank :title="$title ?? null" class="overflow-hidden">
    <div class="w-full">
      <div class="">
        {{ $slot }}
      </div>
    </div>
  </x-layouts.blank>
@endif