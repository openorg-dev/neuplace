<!-- MOBILE TITLE FOR IFRAMES (Scrolls naturally with content) -->
<div x-show="layer.type === 'iframe'" x-cloak>

  <x-ui.page.header class="lg:hidden px-4 flex flex-col gap-8 mt-48 max-md:mb-16 md:mb-24 max-w-4xl mx-auto w-full">

    <div class="flex flex-col gap-4 items-start w-full">

      {{-- Mobile (<768px): source meta + reveal-actions; Tablet (768–1023px): meta + inline actions --}}
      <template x-if="layer.sourceId || layer.source?.id">
        <div class="w-full mb-6">
          <x-sources.identity-row source-id-expr="layer.sourceId || layer.source?.id" name-expr="layer.source?.name"
            avatar-url-expr="layer.source?.avatar_url" origin-expr="layer.source?.origin"
            source-type-expr="layer.source?.source_type"
            primary-domain-expr="layer.source?.primary_domain || layer.source?.domain"
            is-disabled-expr="layer.source?.is_disabled" is-favorite-expr="layer.source?.is_favorite"
            is-watched-expr="layer.source?.is_watched"
            click-expr="$store.stackViewer.push({
              type: 'list',
              context: 'sources',
              title: $store.sourceState.get(layer.sourceId || layer.source?.id).sourceName || layer.source?.name || 'Source',
              icon: 'circle-stack',
              url: '/viewer/sources/' + (layer.source?.slug || layer.sourceSlug),
              sourceSlug: layer.source?.slug || layer.sourceSlug,
              sourceId: layer.sourceId || layer.source?.id,
              source: layer.source
            })" />
        </div>
      </template>

      <flux:heading size="xxl" class="text-balance">
        <span x-text="layer.title"></span>
      </flux:heading>

      <div class="flex items-center gap-6">
        
        <div class="flex flex-wrap items-center gap-4">
          <template x-if="layer.source?.tag">
            <flux:button variant="filled" size="xs" class="!rounded-full cursor-pointer"
              x-on:click.stop="$store.stackViewer.push({
              type: 'list',
              title: layer.source.tag.label,
              context: 'topics',
              topic: layer.source.tag.key,
              url: layer.source.tag.url
            })">
              <span x-text="layer.source.tag.label"></span></flux:button>
          </template>
          <flux:text variant="subtle" x-text="layer.formatted_date" x-show="layer.formatted_date" />
        </div>


        {{-- Keep actions at default 40px touch target with gap-2 so adjacent taps do not miss. --}}
        <div class="flex items-center gap-2">
          <x-viewer.copy-link size="base" />
          <flux:button @click="$store.stackViewer.toggleSave()" variant="ghost" square aria-label="Save">
            <x-phosphor-bookmark-simple-fill x-show="layer.isSaved" class="size-5 text-amber-500" />
            <x-phosphor-bookmark-simple x-show="!layer.isSaved" class="size-5 text-zinc-400" />
          </flux:button>
        </div>
      </div>
    </div>

  </x-ui.page.header>
</div>
