<x-ui.page>

  <x-ui.page.header title="Topics">
    <x-slot:actions>
      <x-ui.total-count :count="count($tags)" entity="topic" />
    </x-slot:actions>
  </x-ui.page.header>

  <x-ui.page.sections>
    @if (count($tags) > 0)
      <x-updates.active-tags :tags="$tags" variant="cards" :title="false" :limit="PHP_INT_MAX" />
    @else
      <div class="flex justify-center mt-8 text-center px-4">
        <flux:text variant="subtle" class="font-mono">
          {{ __('Topics will appear here as your sources are described.') }}
        </flux:text>
      </div>
    @endif
  </x-ui.page.sections>

</x-ui.page>
