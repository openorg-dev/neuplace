@props([
    'totalCount',
    'infiniteScrollEnabled',
    'showTodaySection' => false,
    'showTotalCount' => false,
    'viewMode' => 'list',
    'collectionItemType' => null,
    'forceRead' => false,
    'showAvatar' => $showAvatar,
    'showSenderName' => true,
    'timestampField' => 'sent_at',
    'icon' => null,
    'title' => 'Updates',
    'context' => 'updates',
    'emptyMessage' => "You don't have any updates yet.",
    'permanent' => false,
    'todaySectionTitle' => 'Today',
    'updates' => [],
    'badge' => null,
])

<x-ui.page>

  <x-ui.page.header :title="$title">
    {{-- Phosphor icon name (not component name) so filter pages accept a single attribute. --}}
    @if (isset($prefix))
      <x-slot:prefix>{{ $prefix }}</x-slot:prefix>
    @elseif ($icon)
      <x-slot:prefix>
        {{-- data-page-icon: rendered SVG does not preserve the icon name in markup or tests. --}}
        <x-dynamic-component :component="'phosphor-'.$icon" data-page-icon="{{ $icon }}"
          class="size-8 shrink-0 text-zinc-500" />
      </x-slot:prefix>
    @endif

    @if(isset($badge) && $badge > 0)
      <x-slot:titleSuffix>
        <flux:badge size="sm" variant="solid" color="blue">{{ $badge }}</flux:badge>
      </x-slot:titleSuffix>
    @endif
    @isset($actions)
      <x-slot:actions>
        {{ $actions }}
      </x-slot:actions>
    @endisset
    @isset($primary)
      <x-slot:primary>
        {{ $primary }}
      </x-slot:primary>
    @endisset
    @isset($secondary)
      <x-slot:secondary>
        {{ $secondary }}
      </x-slot:secondary>
    @endisset
  </x-ui.page.header>
   

  <x-ui.page.sections>
    <section>

      <x-ui.infinite-scroll :infinite-scroll-enabled="$infiniteScrollEnabled" :type="$collectionItemType ?? 'updates'">
        @if ($showTodaySection)
          @php
            $tsField = $timestampField ?? 'sent_at';
            $hasToday = collect($updates)->contains(function ($u) use ($tsField) {
                $ts = data_get($u, 'type') === 'burst' ? data_get($u, 'latest_timestamp') : data_get($u, $tsField);
                return $ts &&
                    \Carbon\Carbon::parse($ts)
                        ->timezone(auth()->user()->timezone ?? 'UTC')
                        ->isToday();
            });
            $mainTitle = $hasToday ? $todaySectionTitle ?? 'Today' : 'Recent Updates';
          @endphp

          @if (!empty($updates))
            @include('livewire.updates.partials.group-section', [
                'title' => $mainTitle,
                'items' => $updates,
                'color' => 'teal',
                'count' => count($updates),
                'viewMode' => $viewMode,
                'section' => 'today',
                'collectionItemType' => $collectionItemType,
                'forceRead' => $forceRead,
                'showAvatar' => $showAvatar,
                'showSenderName' => $showSenderName,
                'timestampField' => $timestampField,
            ])
          @endif
        @else
          @if (!empty($updates))
            @include('livewire.updates.list.index', [
                'updates' => $updates,
                'section' => 'all',
                'collectionItemType' => $collectionItemType,
                'forceRead' => $forceRead,
                'showAvatar' => $showAvatar,
                'showSenderName' => $showSenderName,
                'timestampField' => $timestampField,
            ])
          @endif
        @endif

        @if (empty($updates))
          <div class="w-full flex flex-col opacity-60 mt-4">
            <x-ui.skeleton.list count="3" />
            <div class="flex justify-center mt-8 text-center px-4">
              <flux:text variant="subtle" class="font-mono text-sm">
                {{ $emptyMessage }}
              </flux:text>
            </div>
          </div>
        @endif
      </x-ui.infinite-scroll>
    </section>
  </x-ui.page.sections>

  {{ $slot }}

  <script @cspNonce>
    window.currentContext = '{{ $context }}';
    window.currentSourceId = null;
    window.currentSourceSlug = null;
  </script>

</x-ui.page>
