<x-ui.page variant="overlay">
  <x-ui.page.header :title="$title">
    <x-slot:actions>
      <div class="flex items-center gap-2 -translate-y-0.5 shrink-0">
        <flux:button variant="ghost" size="sm" square x-on:click="$dispatch('close-panel')"
          title="{{ __('Back') }}" aria-label="{{ __('Back') }}">
          <x-phosphor-arrow-u-up-left class="size-5" />
        </flux:button>
      </div>
    </x-slot:actions>
  </x-ui.page.header>

  <div class="w-full max-w-4xl self-center pb-16">
    <livewire:settings.mcp-token-form :token-id="$tokenId" />
  </div>
</x-ui.page>
