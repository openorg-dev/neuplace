<div class="w-full">
  <div
    class="w-full flex flex-col items-start gap-4"
    wire:key="{{ $keyPrefix }}aside-home-{{ $revision }}"
    x-data="{
      widgetKeys: {{ Js::from(array_column($widgets, 'type')) }},
      hasPreviousVisible(idx) {
        return this.widgetKeys.slice(0, idx).some((k) => Boolean(widgetItems[k]));
      }
    }"
    x-init="$dispatch('aside-widgets-reset')"
  >
    @foreach ($widgets as $index => $widget)
      @php
        $type = $widget['type'];
        $def = config("asides.widgets.{$type}");
      @endphp
      @if ($def)
        @php
          $isCustomizable = (bool) ($def['customizable'] ?? false);
          $props = array_merge($isCustomizable ? ['topics' => $widget['topics']] : [], ['keyPrefix' => $keyPrefix]);
          $componentKey = $keyPrefix . 'aside-' . str_replace('_', '-', $type) . '-cmp-' . $revision . ($isCustomizable ? '-' . md5(json_encode($widget['topics'])) : '');
        @endphp
        <div
          x-show="widgetItems['{{ $type }}']"
          x-cloak
          class="w-full"
          :class="{ 'pt-4': hasPreviousVisible({{ $index }}) }"
          wire:key="{{ $keyPrefix }}aside-widget-{{ str_replace('_', '-', $type) }}-{{ $revision }}"
        >
          <x-ui.aside.heading :icon="$def['icon'] ?? null">{{ ($widget['title'] ?? null) ?: $def['heading'] }}</x-ui.aside.heading>
          @livewire($def['component'], $props, key($componentKey))
        </div>
      @endif
    @endforeach
  </div>
</div>
