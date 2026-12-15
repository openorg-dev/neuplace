@props([
    // UpdateService::getActiveTags() shape: key, label, sources, unread, faces.
    'tags' => [],
    // Variant: pills (default) | cards
    'variant' => 'pills',
    // Heading; false leaves it out where the page already has a title.
    'title' => 'Top topics',
    // Most tags to show.
    'limit' => 5,
    // How many tags the user has in all; "More" appears when some are not shown.
    'total' => 0,
])

@php
  $vocabulary = app(\App\Services\Tagging\TaggingVocabulary::class);
  $visibleTags = array_slice($tags, 0, $limit);
@endphp

{{-- Topics with the most active sources this week; clicking opens the same topic layer as source row tags. --}}
<section {{ $attributes->merge(['class' => 'flex flex-col']) }}>

  @if ($title)
    <x-ui.section-header :title="$title" />
  @endif

  @if ($variant === 'cards')
    <div class="flex flex-col gap-2">
      @foreach ($visibleTags as $tag)
        <button type="button"
          class="w-full text-left cursor-pointer"
          x-on:click.stop="$store.stackViewer.push({
            type: 'list',
            title: {{ Js::from($tag['label']) }},
            context: 'topics',
            topic: {{ Js::from($tag['key']) }},
            url: {{ Js::from(route('topics.viewer', $tag['key'])) }}
          })">
          <x-ui.list-card class="w-full">
            {{-- Same parts and sizes as a source row: avatar, name, unread badge. --}}
            <div class="flex items-center gap-2 w-full min-w-0">
              {{-- Show recent active source avatars, falling back to the topic icon if none have avatars. --}}
              @if (! empty($tag['faces']))
                <x-updates.source-faces :faces="$tag['faces']" size="lg" class="shrink-0" />
              @else
                <x-topics.avatar :topic="$tag['key']" />
              @endif
              <flux:heading size="md" class="truncate !leading-tight !text-base md:!text-lg">{{ $tag['label'] }}</flux:heading>
              @if ($tag['unread'] > 0)
                <flux:badge variant="outline" color="blue" size="sm" class="shrink-0">{{ $tag['unread'] }}</flux:badge>
              @endif
            </div>
          </x-ui.list-card>
        </button>
      @endforeach
    </div>
  @else
    <div class="flex flex-wrap gap-3">
      @foreach ($visibleTags as $tag)
        <button type="button"
          class="group flex items-center gap-3 pl-4 pr-6 py-4 rounded-full bg-white/5 hover:bg-zinc-800/50 transition-colors cursor-pointer"
          x-on:click.stop="$store.stackViewer.push({
            type: 'list',
            title: {{ Js::from($tag['label']) }},
            context: 'topics',
            topic: {{ Js::from($tag['key']) }},
            url: {{ Js::from(route('topics.viewer', $tag['key'])) }}
          })">
          <x-dynamic-component :component="$vocabulary->tagIcon($tag['key'])" class="size-6 shrink-0 text-zinc-400" />
          <flux:heading size="md">{{ $tag['label'] }}</flux:heading>

          @if (! empty($tag['faces']))
            <x-updates.source-faces :faces="$tag['faces']"
              title="{{ $tag['sources'] }} {{ Str::plural('source', $tag['sources']) }}" />
          @endif

          @if ($tag['unread'] > 0)
            <flux:heading size="md" variant="subtle" class="tabular-nums">{{ $tag['unread'] }}</flux:heading>
          @endif
        </button>
      @endforeach
    </div>
  @endif

  @if ($total > count($visibleTags))
    <div class="flex justify-center mt-4">
      <flux:button
        variant="filled"
        x-on:click="$store.stackViewer.push({
          type: 'list',
          context: 'topics',
          title: 'Topics',
          url: {{ Js::from(route('viewer.topics.index')) }}
        })"
      >
        More
      </flux:button>
    </div>
  @endif

</section>
