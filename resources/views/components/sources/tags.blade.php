@props([
  'source' => null,
  'topic' => null,
  'purpose' => null,
  'size' => 'sm',
  // Users see both topic and purpose as a single "tag": show topic if set,
  // otherwise purpose (both clickable). publication is never stored (written
  // as null; see TaggingVocabulary::DEFAULT_PURPOSE).
  // showPurpose is only for the edit panel, which displays purpose alongside topic.
  'showPurpose' => false,
  // Show "Uncategorized" when no topic or purpose is available.
  'showEmptyState' => true,
  // Clicking any tag (including "Uncategorized") opens all updates for that tag.
  'clickable' => true,
  // Render as a button in source headers so it looks clickable and distinct from plain type labels.
  'asButton' => false,
])

@php
  $vocabulary = app(\App\Services\Tagging\TaggingVocabulary::class);

  $topic = $topic ?? data_get($source, 'topic');
  $purpose = $purpose ?? data_get($source, 'purpose');

  $resolvedTag = $vocabulary->displayTagFor(
    $topic,
    $purpose,
    data_get($source, 'status_tagging'),
    auth()->user(),
    filter_var($showEmptyState, FILTER_VALIDATE_BOOLEAN),
  );

  $tag = $resolvedTag['key'] ?? null;
  $tagLabel = $resolvedTag['label'] ?? null;
  $tagUrl = $resolvedTag['url'] ?? null;
  $showNoTopicBadge = $resolvedTag['empty'] ?? false;

  // Edit panel extra purpose: omit if the displayed tag is already the purpose.
  $purposeLabel = $purpose !== $tag ? $vocabulary->tagLabel($purpose) : null;
  $showPurposeLabel = auth()->user()?->usesAutoTagging()
    && filter_var($showPurpose, FILTER_VALIDATE_BOOLEAN)
    && $vocabulary->isValidPurpose($purpose)
    && $purposeLabel;

  $isClickable = filter_var($clickable, FILTER_VALIDATE_BOOLEAN);
@endphp

{{-- Render nothing when no tag is available rather than showing a placeholder. --}}
@if ($tagLabel || $showPurposeLabel || $showNoTopicBadge)
  <div {{ $attributes->merge(['class' => 'flex items-center gap-2 min-w-0']) }}>
    @if ($tagLabel && filter_var($asButton, FILTER_VALIDATE_BOOLEAN) && $isClickable)
      <flux:button variant="filled" size="xs" class="!rounded-full cursor-pointer"
        x-on:click.stop="$store.stackViewer.push({
          type: 'list',
          title: {{ Js::from($tagLabel) }},
          context: 'topics',
          topic: {{ Js::from($tag) }},
          url: {{ Js::from($tagUrl) }}
        })">{{ $tagLabel }}</flux:button>
    @elseif ($tagLabel)
      <x-dynamic-component :component="$vocabulary->tagIcon($tag)" class="size-4 shrink-0 text-zinc-400" />

      {{-- "Uncategorized" is muted to indicate missing info, while remaining clickable. --}}
      @if ($isClickable)
        {{-- Use Js::from() because Blade directives are not compiled inside component attributes; .stop avoids triggering parent card clicks. --}}
        <flux:text size="{{ $size }}" :variant="$showNoTopicBadge ? 'subtle' : null"
          class="shrink-0 cursor-pointer hover:!text-white transition-colors"
          x-on:click.stop="$store.stackViewer.push({
            type: 'list',
            title: {{ Js::from($tagLabel) }},
            context: 'topics',
            topic: {{ Js::from($tag) }},
            url: {{ Js::from(route('topics.viewer', $tag)) }}
          })">{{ $tagLabel }}</flux:text>
      @else
        <flux:text size="{{ $size }}" :variant="$showNoTopicBadge ? 'subtle' : null" class="shrink-0">{{ $tagLabel }}</flux:text>
      @endif
    @endif

    {{-- Purpose follows topic in a muted tone so it reads separately from adjacent live counters. --}}
    @if ($showPurposeLabel)
      <flux:text size="{{ $size }}" variant="subtle" class="shrink-0">{{ $purposeLabel }}</flux:text>
    @endif
  </div>
@endif
