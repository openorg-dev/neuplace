<div>
  @if ($authorized && $hasOtherUpdates)
    <section class="mt-16 pb-16 space-y-6">
      <x-ui.section-header :title="'Latest from ' . $sourceName" />

      <div>
        @foreach ($updates as $update)
          @include('livewire.updates.list.item', [
              'update' => $update,
              'timestampField' => 'sent_at',
              'section' => 'latest',
              'showAvatar' => true,
              'showSenderName' => false,
              'showCheckbox' => false,
              'forceRead' => false, // keep read rows un-dimmed
              'activeId' => $currentUpdateId,
          ])
        @endforeach
      </div>

      @if ($hasMore)
        <div class="flex justify-center">
        <flux:button
          variant="filled"
          @click="$store.stackViewer.push({
            type: 'list',
            context: 'sources',
            title: {{ Js::from($sourceName ?? 'Source') }},
            icon: 'circle-stack',
            url: {{ Js::from('/viewer/sources/' . $sourceSlug) }},
            sourceSlug: {{ Js::from($sourceSlug) }},
            sourceId: {{ $sourceId }}
          })"
        >
          More
        </flux:button>
      </div>
      @else
        <div class="flex justify-center">
          <flux:text variant="subtle">That's everything from {{ $sourceName }}.</flux:text>
        </div>
      @endif
    </section>
  @endif
</div>
