@php
  $related = $this->relatedSources;
  $reason = $related['reason'];
  $updates = $related['updates'];
@endphp

{{-- Hidden when the module or user setting is off, or when there is no focus source.
     Otherwise renders a single-line empty state without illustration. --}}
@if (!in_array($reason, ['module_disabled', 'feature_off', 'no_focus_source', 'error'], true))
  {{-- Offsets the parent space-y-24 (6rem) above <x-ui.infinite-scroll>'s 4rem slot, leaving a 4rem gap. --}}
  <section class="-mt-24">
    <x-ui.section-header :title="$reason === 'ok' ? 'More in ' . $related['topic_label'] : 'More like this'" />

    @if ($reason === 'ok')
      {{-- Uses a distinct section name to avoid selection collisions; hideOlderHeader omits the "Older activity" divider in a 5-row section. --}}
      @include('livewire.updates.list.index', [
          'updates' => $updates,
          'section' => 'related',
          'timestampField' => 'sent_at',
          'forceRead' => false,
          'showAvatar' => true,
          'showSenderName' => true,
          'collectionItemType' => 'updates',
          'hideOlderHeader' => true,
      ])

    @elseif ($reason === 'pending')
      <flux:text variant="subtle" class="text-sm">
          We're still working out what this source is about. Check back shortly.
      </flux:text>

    @elseif ($reason === 'no_topic')
      {{-- Intentionally avoids saying "not found": the model chose to leave the topic blank for broad sources. --}}
      <flux:text variant="subtle" class="text-sm">
          This source covers a bit of everything, so there's nothing to compare it with.
      </flux:text>

    @elseif ($reason === 'no_updates')
      <flux:text variant="subtle" class="text-sm">
          Nothing new from the other sources you follow on this topic.
      </flux:text>

    @else
      <flux:text variant="subtle" class="text-sm">
          This is the only source you follow on this topic.
      </flux:text>
    @endif
  </section>
@endif
