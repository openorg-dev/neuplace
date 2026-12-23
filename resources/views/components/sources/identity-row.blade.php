@props([
    'sourceIdExpr' => 'null',
    'nameExpr' => 'null',
    'avatarUrlExpr' => 'null',
    'originExpr' => 'null',
    'sourceTypeExpr' => 'null',
    'primaryDomainExpr' => 'null',
    'isDisabledExpr' => 'false',
    'isFavoriteExpr' => 'false',
    'isWatchedExpr' => 'false',
    'editUrlExpr' => null,
    'clickExpr' => null,
])

<div class="w-full">
  {{-- Mobile (<768px): meta + row-actions --}}
  <div
    class="md:hidden w-full"
    x-data="sourceListItem(
      {{ $sourceIdExpr }},
      Boolean($store.sourceState.sources[String({{ $sourceIdExpr }})] ? $store.sourceState.sources[String({{ $sourceIdExpr }})].isSourceDisabled : {{ $isDisabledExpr }}),
      Boolean($store.sourceState.sources[String({{ $sourceIdExpr }})] ? $store.sourceState.sources[String({{ $sourceIdExpr }})].isSourceFavorited : {{ $isFavoriteExpr }}),
      Boolean($store.sourceState.sources[String({{ $sourceIdExpr }})] ? $store.sourceState.sources[String({{ $sourceIdExpr }})].isSourceWatched : {{ $isWatchedExpr }}),
      {{ $nameExpr }} || '',
      {{ $primaryDomainExpr }} || '',
      {{ 3 + (int) config('sources.edit_enabled') }}
    )"
    x-on:click.outside="closeActions()"
    {{-- When actions are open, swiping this row closes the menu instead of the reader; when closed, touches bubble to pop the layer. --}}
    x-on:touchstart="if (showActions) { $event.stopPropagation(); handleTouchStart($event); }"
    x-on:touchmove="if (showActions) { handleTouchMove($event); }"
    x-on:touchend="if (showActions) { $event.stopPropagation(); handleTouchEnd($event); }"
  >
    <x-ui.row-actions :swipe="false" :edit-url-expr="$editUrlExpr">
      @if ($clickExpr)
        <button
          type="button"
          @click="if (showActions) { closeActions(); } else { {{ $clickExpr }}; }"
          class="flex items-center text-left cursor-pointer hover:opacity-80 transition-opacity focus:outline-none rounded-lg min-w-0"
        >
          <x-sources.meta
            variant="inline"
            :name-expr="$nameExpr"
            :origin-expr="$originExpr"
            :source-type-expr="$sourceTypeExpr"
            :id-expr="$sourceIdExpr"
            :avatar-url-expr="$avatarUrlExpr"
            iconSize="size-5"
            size="lg"
            :inlineAvatar="true"
          />
        </button>
      @else
        <div class="flex items-center min-w-0">
          <x-sources.meta
            variant="inline"
            :name-expr="$nameExpr"
            :origin-expr="$originExpr"
            :source-type-expr="$sourceTypeExpr"
            :id-expr="$sourceIdExpr"
            :avatar-url-expr="$avatarUrlExpr"
            iconSize="size-5"
            size="lg"
            :inlineAvatar="true"
          />
        </div>
      @endif
    </x-ui.row-actions>
  </div>

  {{-- Tablet & up (>=768px): meta + inline actions without type label --}}
  <div class="hidden md:flex items-center justify-between gap-2 w-full min-w-0">
    @if ($clickExpr)
      <button
        type="button"
        @click="{{ $clickExpr }}"
        class="flex items-center text-left cursor-pointer hover:opacity-80 transition-opacity focus:outline-none rounded-lg min-w-0"
      >
        <x-sources.meta
          variant="inline"
          :name-expr="$nameExpr"
          :origin-expr="$originExpr"
          :source-type-expr="$sourceTypeExpr"
          :id-expr="$sourceIdExpr"
          :avatar-url-expr="$avatarUrlExpr"
          iconSize="size-5"
          size="lg"
          :inlineAvatar="true"
        />
      </button>
    @else
      <div class="flex items-center min-w-0">
        <x-sources.meta
          variant="inline"
          :name-expr="$nameExpr"
          :origin-expr="$originExpr"
          :source-type-expr="$sourceTypeExpr"
          :id-expr="$sourceIdExpr"
          :avatar-url-expr="$avatarUrlExpr"
          iconSize="size-5"
          size="lg"
          :inlineAvatar="true"
        />
      </div>
    @endif

    <x-sources.actions
      :source-id-expr="$sourceIdExpr"
      :origin-expr="$originExpr"
      :source-type-expr="$sourceTypeExpr"
      :primary-domain-expr="$primaryDomainExpr"
      :edit-url-expr="$editUrlExpr"
      :show-type="false"
    />
  </div>
</div>
