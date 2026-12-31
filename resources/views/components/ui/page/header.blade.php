@props([
    'title' => null,
    'titleExpr' => null,
    'titleSize' => 'xxl', // Title font size
    'marginBottom' => '', // Bottom spacing
])

<header {{ $attributes->merge(['class' => "flex flex-col gap-4 md:gap-6 w-full mt-8 lg:mt-16 mb-12 {$marginBottom}"]) }}>

  {{-- Single row at all widths: title on the left, primary and actions on the right. --}}
  <div class="flex flex-row items-center justify-between w-full gap-4">

    {{-- min-w-0 is required so title truncation works instead of squeezing the right container. --}}
    <div class="flex items-center gap-2 min-w-0 flex-1">
      {{-- Optional prefix (icon, back button) rendered before any title variant. --}}
      @isset($prefix)
        {{ $prefix }}
      @endisset

      @if ($titleExpr)
        <flux:heading size="{{ $titleSize }}" class="truncate" x-text="{{ $titleExpr }}">{{ $title }}</flux:heading>
       
        @isset($titleSuffix)
          {{ $titleSuffix }}
        @endisset
      @elseif ($title)
        <flux:heading size="{{ $titleSize }}" class="truncate">{{ $title }}</flux:heading>
        @isset($titleSuffix)
          {{ $titleSuffix }}
        @endisset
      @else
        {{ $slot }}
      @endif
    </div>

    {{-- Keep right container hidden when only primary is set so no empty gap is left. --}}
    @if (isset($primary) || isset($actions))
      {{-- shrink-0 prevents counters and buttons from compressing on narrow screens. --}}
      <div @class(['flex items-center justify-end gap-4 shrink-0', 'hidden' => ! isset($actions)])>
        {{-- Primary slot is kept hidden for now while pages still populate it. --}}
        @isset($primary)
          <div class="hidden">
            {{ $primary }}
          </div>
        @endisset

        @isset($actions)
          {{ $actions }}
        @endisset
      </div>
    @endif


    
  </div>

   @if (isset($secondary) )
      <div class="flex items-center justify-start gap-4 w-full lg:w-auto lg:flex-1 min-w-0">      
          {{ $secondary }} 
      </div>
    @endif

</header>
