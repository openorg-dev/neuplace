@props([
    'heading' => null,
    'icon' => null,
    'label' => null,
])

@php
  $ariaLabel = $label ?? $heading;
@endphp

<aside
  {{ $attributes->merge(['class' => 'hidden lg:flex lg:flex-col lg:items-start lg:gap-4 lg:w-60 lg:fixed lg:left-4 lg:top-1/2 lg:-translate-y-1/2 lg:z-[1000] lg:max-h-[70vh]']) }}
  @if ($ariaLabel) aria-label="{{ $ariaLabel }}" @endif
  x-transition:enter="transition ease-out duration-300"
  x-transition:enter-start="opacity-0 -translate-x-4"
  x-transition:enter-end="opacity-100 translate-x-0"
  x-transition:leave="transition ease-in duration-200"
  x-transition:leave-start="opacity-100 translate-x-0"
  x-transition:leave-end="opacity-0 -translate-x-4"
>
  @if ($heading)
    <div class="w-full lg:pl-4 shrink-0">
      <x-ui.aside.heading :icon="$icon" :flush="true">{{ $heading }}</x-ui.aside.heading>
    </div>
  @endif

  <div
    class="w-full min-h-0 flex-1 flex flex-col items-start gap-4 lg:pl-4 lg:overflow-y-auto no-scrollbar"
    x-data="{
      fadeTop: false,
      fadeBottom: false,
      ro: null,
      mo: null,
      updateFade() {
        const el = this.$el;
        const overflow = el.scrollHeight - el.clientHeight > 1;
        this.fadeTop = overflow && el.scrollTop > 1;
        this.fadeBottom = overflow && (el.scrollTop + el.clientHeight < el.scrollHeight - 1);
      },
      get maskStyle() {
        if (!this.fadeTop && !this.fadeBottom) return '';
        const top = this.fadeTop ? 'transparent 0px, black 32px' : 'black 0px';
        const bottom = this.fadeBottom ? 'black calc(100% - 96px), transparent 100%' : 'black 100%';
        const grad = 'linear-gradient(to bottom, ' + top + ', ' + bottom + ')';
        return 'mask-image: ' + grad + '; -webkit-mask-image: ' + grad + ';';
      },
      init() {
        this.$nextTick(() => this.updateFade());
        this.ro = new ResizeObserver(() => this.updateFade());
        this.ro.observe(this.$el);
        this.mo = new MutationObserver(() => this.$nextTick(() => this.updateFade()));
        this.mo.observe(this.$el, { childList: true, subtree: true, attributes: true, attributeFilter: ['style', 'class'] });
      },
      destroy() {
        this.ro?.disconnect();
        this.mo?.disconnect();
      }
    }"
    @scroll.passive="updateFade()"
    :style="maskStyle"
  >
    {{ $slot }}
  </div>

  @isset($footer)
    {{-- Footer aligns flush with the aside heading outside the scroll fade mask. --}}
    <div class="w-full lg:pl-4 pt-2 shrink-0">
      <x-ui.aside.group>
        {{ $footer }}
      </x-ui.aside.group>
    </div>
  @endisset
</aside>
