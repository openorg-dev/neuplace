@props(['name', 'size', 'imgUrl', 'domain'])

<flux:avatar circle name="{{ $name }}" src="{{ $imgUrl }}" :size="$size" {{ $attributes }} />