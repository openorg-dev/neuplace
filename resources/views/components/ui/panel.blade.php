@props([
    'title' => null,
    'titleExpr' => null,
    'showClose' => false,
    'closeAction' => '$store.stackViewer.pop()',
])

<x-ui.page {{ $attributes->merge(['class' => 'flex-1 overflow-y-auto']) }}>
  <x-ui.page.sections>


    @if ($title || $titleExpr)
      <x-ui.page.header :title="$title" :titleExpr="$titleExpr" titleSize="xl">
        @if ($showClose)
          <x-slot:actions>
            <button @click="{{ $closeAction }}"
              class="p-2 -mr-2 text-zinc-400 hover:text-white hover:bg-white/10 rounded-full transition-colors">
              <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none"
                stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <path d="M18 6 6 18" />
                <path d="m6 6 12 12" />
              </svg>
            </button>
          </x-slot:actions>
        @endif
      </x-ui.page.header>
    @endif

    {{ $slot }}

  </x-ui.page.sections>
</x-ui.page>
