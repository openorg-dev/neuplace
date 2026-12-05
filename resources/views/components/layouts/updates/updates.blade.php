<div class="flex items-start max-md:flex-col">
  <div class="flex-1 self-stretch max-md:pt-6">

    <div class="flex items-center space-x-2">
      <flux:avatar circle size="xs" src="{{ $icon ?? '' }}"
            name="{{$heading}}" color="zinc"  class="text-zinc-200" />
      
    <flux:heading size="xl">{{ $heading ?? '' }}</flux:heading>
    </div>
    

    {{-- <flux:subheading>{{ $subheading ?? '' }}</flux:subheading> --}}
    <div class="w-full mt-6">
      {{ $slot }}
    </div>
  </div>
</div>
