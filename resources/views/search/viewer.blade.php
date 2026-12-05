<x-layouts.viewer>
  <div class="w-full">
    <livewire:global-search :query="$query ?? ''" :from="$from ?? null" :sourceId="$sourceId ?? null"
      :sourceName="$sourceName ?? null" :initialDeepLinkId="$publicId ?? null" />
  </div>
</x-layouts.viewer>