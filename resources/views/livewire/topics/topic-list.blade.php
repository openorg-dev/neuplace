@php
  // Shared list configuration; topic list only differs in filtering.
  $forceRead = true;
  $showAvatar = true;
  $showSenderName = true;
  $timestampField = 'sent_at';
@endphp

<div>
  <x-updates.viewer-list
    context="topics"
    :title="$topicLabel ?? 'Topic'"
    emptyMessage="None of the sources you follow have sent anything on this topic."
    :forceRead="$forceRead"
    :showAvatar="$showAvatar"
    :showSenderName="$showSenderName"
    :timestampField="$timestampField"
    :collectionItemType="$collectionItemType"
    showTotalCount="true"
    :infiniteScrollEnabled="$infiniteScrollEnabled"
    :totalCount="$totalCount"
    :showTodaySection="$showTodaySection"
    :updates="$groupedUpdates"
    :viewMode="$viewMode ?? 'list'">

    {{-- Count reflects page-load state (not live-bound). "Mark all read" is
         intentionally omitted to avoid clearing dozens of sources in one click. --}}
    <x-slot:primary>
      @if ($topicSummary['unread'] > 0)
        <flux:text class="text-blue-400 tabular-nums">
          {{ $topicSummary['unread'] }} New {{ Str::plural('update', $topicSummary['unread']) }}
        </flux:text>
      @else
        <flux:text variant="subtle">All caught up</flux:text>
      @endif
    </x-slot:primary>

    {{-- Show recent active source avatars before the title on desktop; fall back to the topic icon on mobile or when empty. --}}
    <x-slot:prefix>
      @if (! empty($topicSummary['faces']))
        <div class="hidden md:block shrink-0">
          <x-updates.source-faces :faces="$topicSummary['faces']" size="md" />
        </div>
        <div class="md:hidden">
          <x-topics.avatar :topic="$topic" />
        </div>
      @else
        <x-topics.avatar :topic="$topic" />
      @endif
    </x-slot:prefix>

    <x-slot:actions>
      {{-- Below lg (no aside there): button to the topic's sources page. Desktop: plain text, the aside lists the sources. --}}
      @if ($topicSummary['sources'] > 0)
        <button type="button" class="lg:hidden flex items-center gap-4 cursor-pointer group"
          x-on:click.stop="$store.stackViewer.push({
            type: 'list',
            context: 'topics',
            topic: {{ Js::from($topic) }},
            topicView: 'sources',
            title: {{ Js::from(($topicLabel ?? 'Topic').' sources') }},
            url: {{ Js::from(route('viewer.topics.sources', $topic)) }}
          })">
          <flux:text variant="subtle" class="tabular-nums whitespace-nowrap group-hover:text-zinc-300 transition-colors">
            {{ $topicSummary['sources'] }} {{ Str::plural('source', $topicSummary['sources']) }}
          </flux:text>
        </button>
        <flux:text variant="subtle" class="hidden lg:block tabular-nums whitespace-nowrap">
          {{ $topicSummary['sources'] }} {{ Str::plural('source', $topicSummary['sources']) }} this week
        </flux:text>
      @else
        <flux:text variant="subtle" class="hidden md:block">No sources active this week</flux:text>
      @endif
    </x-slot:actions>

  </x-updates.viewer-list>
</div>
