<x-ui.page>

  @php
    $user = auth()->user();

    $navGroups = require resource_path('views/settings/partials/_nav-groups.php');
    $integrationsNeedAttention = $user && app(\App\Services\IntegrationHealthService::class)->needsAttention($user);
    $aiNeedsAttention = auth()->user()?->can('ce-admin') && app(\App\Services\Ai\AiConnectionHealth::class)->needsAttention();

    // Each section has its own URL (/settings/{section}); unknown or empty opens Profile.
    $sectionSlugs = collect($navGroups)->pluck('items')->flatten(1)->pluck('id')->all();
    // Appearance now lives on the Home page; old links still land there.
    // AI now lives on the System page; old links still land there.
    $page = match ($page ?? null) { 'appearance' => 'aside', 'ai' => 'system', default => $page ?? null };
    $initialSection = in_array($page, $sectionSlugs, true) ? $page : 'aside';
  @endphp

  <div
    x-data="{
      active: '{{ $initialSection }}',
      labels: {{ Js::from(collect($navGroups)->pluck('items')->flatten(1)->pluck('label', 'id')) }},
      select(slug) {
        if (this.active === slug) return;
        this.active = slug;
        const url = '/settings/' + slug;
        const store = window.Alpine && Alpine.store('stackViewer');
        // Update the settings layer in history state so back/forward reloads the active section.
        let state = history.state;
        if (store && Array.isArray(store.stack)) {
          const layer = store.stack.find((l) => l.context === 'settings');
          if (layer && layer.url) {
            const next = new URL(layer.url, window.location.origin);
            next.searchParams.set('page', slug);
            layer.url = next.pathname + next.search;
            state = { ...(history.state || {}), stack: JSON.parse(JSON.stringify(store.stack)) };
          }
          store.currentPath = url;
        }
        // Use replaceState so the stack keeps its own history entry.
        try { history.replaceState(state, '', url); } catch (e) {}
        let node = this.$el.parentElement;
        while (node && node !== document.body) {
          const oy = getComputedStyle(node).overflowY;
          if (oy === 'auto' || oy === 'scroll') { node.scrollTop = 0; break; }
          node = node.parentElement;
        }
      }
    }"
    x-on:settings-select.window="select($event.detail)"
    class="w-full max-w-4xl self-center pb-16"
  >

    {{-- The shared page header carries the one page heading: the active section's name. The section picker is mobile-only (desktop uses the aside list). --}}
    <div>
      <x-ui.page.header :title="collect($navGroups)->pluck('items')->flatten(1)->firstWhere('id', $initialSection)['label'] ?? 'Home'" titleExpr="labels[active]">
        <x-slot:actions>
          {{-- Shares panel, row, and selected indicator styling with x-ui.aside. --}}
          <div class="relative lg:hidden" x-data="{ open: false }" x-on:click.outside="open = false" x-on:keydown.escape.window="open = false">
            <flux:button variant="ghost" class="cursor-pointer !rounded-full !px-4 bg-zinc-800/60 text-zinc-100" x-on:click="open = !open" aria-haspopup="menu" x-bind:aria-expanded="open">
              <span class="flex items-center gap-2">
                @foreach ($navGroups as $group)
                  @foreach ($group['items'] as $item)
                    <span x-show="active === '{{ $item['id'] }}'" @if ($initialSection !== $item['id']) style="display: none" @endif>{{ $item['label'] }}</span>
                  @endforeach
                @endforeach
                <x-phosphor-caret-down class="size-3.5 text-zinc-400 transition-transform" x-bind:class="open ? 'rotate-180' : ''" />
              </span>
            </flux:button>

            <div x-show="open" x-cloak role="menu" aria-label="Settings sections"
              x-transition:enter="transition ease-out duration-150 origin-top-right"
              x-transition:enter-start="opacity-0 scale-95 -translate-y-2"
              x-transition:enter-end="opacity-100 scale-100 translate-y-0"
              x-transition:leave="transition ease-in duration-150 origin-top-right"
              x-transition:leave-start="opacity-100 scale-100 translate-y-0"
              x-transition:leave-end="opacity-0 scale-95 -translate-y-2"
              class="absolute top-full right-0 mt-3 bg-zinc-800/50 backdrop-blur-2xl rounded-2xl ring-1 ring-black/50 p-2 min-w-[220px] z-50 flex flex-col">
              @foreach ($navGroups as $group)
                @if (! $loop->first)
                  <div class="my-2"><flux:separator /></div>
                @endif
                @foreach ($group['items'] as $item)
                  <button type="button" role="menuitem"
                    class="w-full cursor-pointer flex items-center justify-between mb-1 px-4 py-3 rounded-xl text-sm font-medium text-zinc-200 transition-colors hover:bg-zinc-800 focus:outline-none focus-visible:bg-zinc-800"
                    x-bind:class="active === '{{ $item['id'] }}' ? '!bg-zinc-700' : ''"
                    x-on:click="open = false; select('{{ $item['id'] }}')">
                    <span>{{ $item['label'] }}</span>
                    <span class="flex items-center gap-2">
                      @if ($item['id'] === 'integrations' && $integrationsNeedAttention)
                        <x-ui.settings.attention-mark />
                      @endif
                      @if ($item['id'] === 'system')
                        <x-ui.settings.attention-mark :show="$aiNeedsAttention" event="ai-attention-changed" />
                      @endif
                      @if ($item['id'] === 'media-screen')
                        <flux:badge size="sm" color="zinc">Beta</flux:badge>
                      @endif
                      @if ($item['id'] === 'system' && auth()->user()?->can('ce-admin') && app(\App\Services\Ce\CeUpdateService::class)->isUpdateAvailable())
                        <flux:badge size="sm" color="blue">Update</flux:badge>
                      @endif
                      <x-phosphor-check class="size-3 text-zinc-400" x-show="active === '{{ $item['id'] }}'" x-cloak />
                    </span>
                  </button>
                @endforeach
              @endforeach
              <div class="my-2"><flux:separator /></div>
              <button type="button" role="menuitem"
                class="w-full cursor-pointer flex items-center mb-1 px-4 py-3 rounded-xl text-sm font-medium text-zinc-200 transition-colors hover:bg-zinc-800 focus:outline-none focus-visible:bg-zinc-800"
                x-on:click="open = false; Livewire.dispatch('ui.stack.push', { type: 'list', context: 'trash', title: 'Trash', icon: 'trash', url: '{{ route('trash.viewer') }}' })">Trash</button>
            </div>
          </div>
        </x-slot:actions>
      </x-ui.page.header>
    </div>


    <div class="min-w-0">

      <!-- Section: Profile -->
      <section id="profile" x-show="active === 'profile'" @if ($initialSection !== 'profile') style="display: none" @endif>
        <livewire:settings.profile />
      </section>

      <!-- Section: Integrations -->
      <section id="integrations" x-show="active === 'integrations'" @if ($initialSection !== 'integrations') style="display: none" @endif>
        <div class="flex flex-col gap-10">
          <livewire:integrations.google-viewer :embedded="true" />
          @if (config('neuplace.mcp', true))
            <livewire:settings.mcp-tokens />
          @endif
        </div>
      </section>

      <!-- Section: Retention period -->
      <section id="retention" x-show="active === 'retention'" @if ($initialSection !== 'retention') style="display: none" @endif>
        <livewire:settings.retention-settings />
      </section>

      <!-- Section: Content -->
      <section id="content" x-show="active === 'content'" @if ($initialSection !== 'content') style="display: none" @endif>
        {{-- One group, no section heading: the page heading is enough. --}}
        <x-ui.settings.card>
          <livewire:settings.source-settings :bare="true" />
          <livewire:settings.updates-settings :bare="true" />
        </x-ui.settings.card>
      </section>

      <!-- Section: Home -->
      <section id="aside" x-show="active === 'aside'" @if ($initialSection !== 'aside') style="display: none" @endif>
        <div class="flex flex-col gap-10">
          <livewire:settings.aside-settings />
          <x-ui.settings.group>
            <x-ui.settings.group-title>{{ __('Background') }}</x-ui.settings.group-title>
            <livewire:settings.appearance />
          </x-ui.settings.group>
        </div>
      </section>

      @if (config('neuplace.media_screen'))
        <!-- Section: Media screen -->
        <section id="media-screen" x-show="active === 'media-screen'" @if ($initialSection !== 'media-screen') style="display: none" @endif>
          <x-settings.media-screen />
        </section>
      @endif

      <!-- Section: Keyboard shortcuts -->
      <section id="shortcuts" x-show="active === 'shortcuts'" @if ($initialSection !== 'shortcuts') style="display: none" @endif>
        <x-settings.keyboard-shortcuts />
      </section>

      @if (auth()->user()?->can('ce-admin'))
      <!-- Section: System (CE Admin): AI, then updates -->
      <section id="system" x-show="active === 'system'" @if ($initialSection !== 'system') style="display: none" @endif>
        <div class="flex flex-col gap-10">
          <x-ui.settings.group>
            <x-ui.settings.group-title>{{ __('AI') }}</x-ui.settings.group-title>
            <livewire:settings.ai-settings />
          </x-ui.settings.group>
          <x-ui.settings.group>
            <x-ui.settings.group-title>{{ __('Updates') }}</x-ui.settings.group-title>
            <livewire:settings.system-update />
          </x-ui.settings.group>
        </div>
      </section>
      @endif

    </div>
  </div>

</x-ui.page>
