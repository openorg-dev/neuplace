@props([
    'show' => false,
    // Browser event carrying { needed: bool }, for settings that change without a page load.
    'event' => null,
])

<span role="img" aria-label="Needs attention" title="Needs attention"
  @if ($event)
    x-data="{ needed: @js((bool) $show) }" x-show="needed" x-on:{{ $event }}.window="needed = $event.detail.needed"
    @unless ($show) style="display: none" @endunless
  @endif
><x-phosphor-warning-circle-fill class="size-4 text-orange-400" /></span>
