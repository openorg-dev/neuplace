<x-ui.page variant="overlay">
  <x-ui.page.header title="Browse" />

  <x-ui.page.sections>
    <div
      class="w-full flex flex-col items-start gap-4"
      x-data="{
        widgetItems: {},
        setWidgetItems(key, has) {
          this.widgetItems = { ...this.widgetItems, [key]: Boolean(has) };
        }
      }"
      @aside-widget-has-items="setWidgetItems($event.detail.key, $event.detail.hasItems)"
      @aside-widgets-reset="widgetItems = {}"
    >
      @if ($listHeading)
        <div class="w-full">
          <x-ui.aside.heading :icon="$listIcon">{{ $listHeading }}</x-ui.aside.heading>
          @livewire($componentName, array_merge($componentProps, ['keyPrefix' => $layerKeyPrefix]), key($layerKeyPrefix . $aside))
        </div>
      @else
        @livewire($componentName, array_merge($componentProps, ['keyPrefix' => $layerKeyPrefix]), key($layerKeyPrefix . $aside))
      @endif
    </div>
  </x-ui.page.sections>
</x-ui.page>
