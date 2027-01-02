<x-ui.page>
  {{-- Same column as the Settings page: heading and cards share one left edge. --}}
  <div class="w-full max-w-4xl self-center pb-16">
    <x-ui.page.header :title="$title" />

    <livewire:settings.mcp-token-form :token-id="$tokenId" />
  </div>
</x-ui.page>
