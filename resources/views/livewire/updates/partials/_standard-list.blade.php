@props([
    'totalCount',
    'infiniteScrollEnabled',
    'showTodaySection' => false,
    'todayUpdates' => [],
    'olderUpdates' => [],
    'updates' => [],
    'viewMode' => 'list',
    'collectionItemType' => null,
    'forceRead' => false,
    'showAvatar' => true,
    'showSenderName' => true,
    'timestampField' => 'sent_at',
    'icon' => null,
    'title' => 'Updates',
    'context' => 'updates',
    'emptyMessage' => "You don't have any updates yet.",
    'permanent' => false,
    'todaySectionTitle' => 'Today',
    'hasHeaderActions' => false,
])

<div class="w-full">

    {{-- Contextual Actions Teleport (Promoted to Masthead) --}}

    {{-- Header actions bar (Legacy area - simplified) --}}
    @if ($hasHeaderActions && $context !== 'trash')
        <div class="flex items-center justify-between px-4 md:px-0">
            <div class="flex items-center gap-2">
               {{-- Contextual list actions would go here --}}
            </div>
        </div>
    @endif



    <!-- Actions moved to viewer.blade.php -->

    <div class="max-w-6xl px-8 mx-auto">
      <x-ui.infinite-scroll :infinite-scroll-enabled="$infiniteScrollEnabled" :type="$collectionItemType ?? 'updates'">
        @if ($showTodaySection)
            {{-- TODAY SECTION --}}
            @if (!empty($todayUpdates))
                @include('livewire.updates.partials.group-section', [
                    'title' => $todaySectionTitle,
                    'items' => $todayUpdates,
                    'viewMode' => $viewMode,
                    'section' => 'today',
                    'collectionItemType' => $collectionItemType,
                    'forceRead' => $forceRead,
                    'showAvatar' => $showAvatar,
                    'showSenderName' => $showSenderName,
                    'timestampField' => $timestampField,
                ])
            @endif

            @if (!empty($olderUpdates))
                @include('livewire.updates.partials.group-section', [
                    'title' => 'Older Activity',
                    'items' => $olderUpdates,
                    'viewMode' => $viewMode,
                    'section' => 'recently-read',
                    'collectionItemType' => $collectionItemType,
                    'forceRead' => $forceRead,
                    'showAvatar' => $showAvatar,
                    'showSenderName' => $showSenderName,
                    'timestampField' => $timestampField,
                ])
            @endif
        @else
            <div class="px-4 md:px-0">
                @if ($viewMode === 'list')
                    @include('livewire.updates.list.index', [
                        'updates' => $updates,
                        'section' => 'all',
                        'collectionItemType' => $collectionItemType,
                        'forceRead' => $forceRead,
                        'showAvatar' => $showAvatar,
                        'showSenderName' => $showSenderName,
                        'timestampField' => $timestampField,
                    ])
                @else
                    @include('livewire.updates.grid.index', [
                        'updates' => $updates,
                    ])
                @endif
            </div>
        @endif

        @php
            $isListEmpty = $showTodaySection ? (empty($todayUpdates) && empty($olderUpdates)) : empty($updates);
        @endphp

        @if ($isListEmpty)
            @php
                $status = $this->activeSource?->status_meta ?? 'success';
            @endphp

            <div class="mt-12">
                @if ($status === \App\Models\Source::STATUS_PENDING || $status === \App\Models\Source::STATUS_PROCESSING)
                    <x-ui.empty-state>
                        <x-slot:icon>
                            <x-phosphor-arrows-clockwise class="size-12 mx-auto text-teal-500 animate-spin-slow mb-4" />
                        </x-slot:icon>
                        <flux:heading level="3" size="lg" class="mb-2">Fetching Updates...</flux:heading>
                        <flux:text variant="subtle" class="max-w-xs mx-auto">
                            We're currently fetching the latest content for <strong>{{ $this->activeSource?->display_name ?? 'this source' }}</strong>. Please check back in a few seconds.
                        </flux:text>
                    </x-ui.empty-state>
                @elseif ($status === \App\Models\Source::STATUS_FAILED)
                    <x-ui.empty-state>
                        <x-slot:icon>
                            <x-phosphor-warning-octagon class="size-12 mx-auto text-red-500 mb-4" />
                        </x-slot:icon>
                        <flux:heading level="3" size="lg" class="mb-2">Sync Connection Issue</flux:heading>
                        <flux:text variant="subtle" class="max-w-xs mx-auto">
                            We encountered an error while trying to reach this feed. We'll try again automatically, or you can check the URL for issues.
                        </flux:text>
                    </x-ui.empty-state>
                @else
                    <x-ui.empty-state>
                        <flux:text variant="subtle" class="text-xs">
                            {{ $emptyMessage }}
                        </flux:text>
                    </x-ui.empty-state>
                @endif
            </div>
        @endif
    </x-ui.infinite-scroll>

    </div>

    <script @cspNonce>
        window.currentContext = '{{ $context }}';
        window.currentSourceId = null;
        window.currentSourceSlug = null;
    </script>
</div>
