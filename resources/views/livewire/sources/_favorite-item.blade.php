@props([
    'source',
    'context',
    'storeName' => 'favorites',
    'keyPrefix' => null,
    // Items removed from favorites disappear immediately from the favorites list.
    'requireFavorite' => true,
    'requireWatched' => false,
    'stackPayload' => null,
])

@php
  $isCurrent = request()->routeIs('sources.show') && request()->route('source') === $source['slug'];
  $resolvedPayload = $stackPayload ?? \App\Services\Viewer\SourcePayloadBuilder::build((int) $source['id']);
  $openSourceClick = "
    clearTimeout(clickTimer);
    if (\$store.contextMenu.editingSource === {$source['id']}) return;
    clickTimer = setTimeout(() => {
      if (!\$store.contextMenu.editingSource) {
        hasNewSinceVisit = false;
        \$wire.selectedSource = {$source['id']};
        let payload = " . \Illuminate\Support\Js::from($resolvedPayload) . ";
        payload.from = \$store.stackViewer.currentContext || 'updates';
        if (payload.source && payload.source.metrics) {
          payload.source.metrics.unread_count = \$store.sourceState.get({$source['id']}).unreadCount;
          payload.source.metrics.total_count = \$store.sourceState.get({$source['id']}).totalCount;
        }
        \$store.stackViewer.push(payload);
      }
    }, 250);
  ";
@endphp

<div x-cloak wire:key="{{ $keyPrefix ?: $storeName }}-item-{{ $source['id'] }}"
  class="w-full"
  @if ($requireFavorite ?? true) x-show="isFavorite" @elseif ($requireWatched ?? false) x-show="isWatched" @endif
  x-data="{
      clickTimer: null,
      hasNewSinceVisit: {{ ($source['has_new_since_visit'] ?? false) ? 'true' : 'false' }},

      get isFavorite() {
          return this.$store.sourceState.get({{ $source['id'] }}).isSourceFavorited;
      },

      get isWatched() {
          return this.$store.sourceState.sources[String({{ $source['id'] }})]
              ? this.$store.sourceState.get({{ $source['id'] }}).isSourceWatched
              : {{ ($source['watchlist_type'] ?? null) !== null ? 'true' : 'false' }};
      },

      get isDisabled() {
          return this.$store.sourceState.get({{ $source['id'] }}).isSourceDisabled;
      },

      get isEditing() {
          return $store.contextMenu.editingSource === {{ $source['id'] }}
              && $store.contextMenu.editingContext === '{{ $context }}';
      },

      init() {
          this.$watch('isEditing', (editing) => {
              if (editing) {
                  this.$nextTick(() => {
                      const editInput = this.$el.querySelector('.edit-input');
                      if (editInput) {
                          editInput.focus();
                          editInput.select();
                      }
                  });
              }
          });
      },

      isCurrent() {
          return $store.stackViewer.activeSourceSlug === '{{ $source['slug'] }}';
      }
  }"
  x-on:contextmenu.prevent="
    $store.contextMenu.open(
      {{ $source['id'] }},
      {{ Js::from($source['name']) }},
      isDisabled,
      {{ $source['is_pinned'] ?? false ? 'true' : 'false' }},
      isFavorite,
      '{{ $context }}', $event)
  "
>
  <div x-show="!isEditing" class="w-full">
    <x-ui.aside.item
      active="$wire.selectedSource === {{ $source['id'] }} || isCurrent()"
      :click="$openSourceClick"
    >
      <x-slot:leading>
        {{-- 32px: responsive sm is size-8 at all widths, matching sm avatars in other lists. --}}
        <x-sources.meta
          :source="$source"
          :id="$source['id']"
          size="sm"
          avatarSize="aside"
          :responsive="true"
          :showName="false"
          :showDomain="false"
        >
          <x-slot:avatarBadge>
            <span x-show="hasNewSinceVisit" x-transition.opacity.duration.200ms
              class="pointer-events-none absolute -bottom-px -right-px size-2 rounded-full bg-blue-500 ring-2 ring-zinc-900"><span class="sr-only">New since your last visit</span></span>
          </x-slot:avatarBadge>
        </x-sources.meta>
      </x-slot:leading>

      <span x-text="$store.sourceState.get({{ $source['id'] }}).sourceName || {{ Js::from($source['name']) }}">{{ $source['name'] }}</span>

      <x-slot:trailing>
        <div class="hidden lg:block">
          <flux:dropdown>
            <flux:button icon:trailing="chevron-down"
              x-on:click.stop="$store.contextMenu.open(
                {{ $source['id'] }},
                {{ Js::from($source['name']) }},
                isDisabled,
                {{ $source['is_pinned'] ?? false ? 'true' : 'false' }},
                isFavorite,
                '{{ $context }}', $event)"
              variant="ghost" size="xs"
              x-bind:class="$store.contextMenu.isOpen &&
                  $store.contextMenu.sourceId === {{ $source['id'] }} ?
                  'opacity-100 scale-100 transition-all duration-150' :
                  'opacity-0 scale-75 group-hover:opacity-100 group-hover:scale-100 transition-all duration-150'">
            </flux:button>

            <flux:menu>
              {{-- Pinning only applies to the Favorites list; other lists ignore pin state. --}}
              @if ($context === 'favorites' && config('asides.pinning_enabled'))
              <flux:menu.item x-on:click.stop="$store.contextMenu.togglePin()">
                <div class="flex items-center gap-2 justify-start w-full">
                  <x-phosphor-push-pin class="size-4" />
                  <span x-text="$store.contextMenu.isPinned ? 'Unpin' : 'Pin'"></span>
                </div>
              </flux:menu.item>
              @endif

              @if ($context === 'watchlist')
              <flux:menu.item x-on:click.stop="$store.sourceState.toggle({{ $source['id'] }}, 'isSourceWatched'); Livewire.dispatch('toggle-watchlist', { sourceId: {{ $source['id'] }} }); $store.contextMenu.close()">
                <div class="flex items-center gap-2 justify-start w-full">
                  <x-phosphor-eye-slash class="size-4" />
                  <span x-text="isWatched ? 'Remove from Watchlist' : 'Add to Watchlist'"></span>
                </div>
              </flux:menu.item>
              @else
              <flux:menu.item x-on:click.stop="$store.contextMenu.toggleFavorite()">
                <div class="flex items-center gap-2 justify-start w-full">
                  <x-phosphor-star class="size-4" />
                  <span x-text="$store.contextMenu.isFavorite ? 'Unfavorite' : 'Favorite'"></span>
                </div>
              </flux:menu.item>
              @endif

              <flux:menu.item
                x-on:click="$store.contextMenu.startEditing($store.contextMenu.sourceId, $store.contextMenu.sourceName, $store.contextMenu.context)">
                <div class="flex items-center gap-2 justify-start w-full">
                  <x-phosphor-pencil-simple class="size-4" />
                  <span>Rename</span>
                </div>
              </flux:menu.item>
            </flux:menu>
          </flux:dropdown>
        </div>
      </x-slot:trailing>
    </x-ui.aside.item>
  </div>

  <div x-show="isEditing" class="w-full">
    <input type="text"
      class="edit-input w-full h-10 px-4 text-sm bg-zinc-800 rounded-full text-white focus:outline-none"
      x-model="$store.contextMenu.editName" @keydown.enter="$store.contextMenu.saveEdit()"
      @keydown.escape="$store.contextMenu.cancelEditing()" @blur="$store.contextMenu.cancelEditing()" x-ref="editInput">
  </div>
</div>
