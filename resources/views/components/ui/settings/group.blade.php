{{-- A titled block: section heading over its card. The page decides the gap between blocks. --}}
<div {{ $attributes->merge(['class' => 'flex flex-col gap-4']) }}>
    {{ $slot }}
</div>
