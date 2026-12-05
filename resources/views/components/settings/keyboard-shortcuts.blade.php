<section class="w-full relative">
  <x-ui.settings.card>
    @foreach (config('shortcuts', []) as $shortcut)
      <x-ui.settings.row :title="$shortcut['label']">
        <x-slot:action>
          <kbd
            class="inline-flex items-center justify-center h-6 px-2 text-xs font-medium text-zinc-300 bg-zinc-800 border border-white/10 rounded-md"
            x-text="$store.shortcuts.keyFor('{{ $shortcut['id'] }}')"
          >{{ ($shortcut['modifier'] === 'mod' ? '⌘ ' : '') . ($shortcut['key'] === 'Escape' ? 'Esc' : strtoupper($shortcut['key'])) }}</kbd>
        </x-slot:action>
      </x-ui.settings.row>
    @endforeach
  </x-ui.settings.card>
</section>
