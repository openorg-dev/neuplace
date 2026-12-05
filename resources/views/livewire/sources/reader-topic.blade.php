<div>
  @if ($authorized && $tag && count($updates) > 0)
    <section class="mt-16 pb-16 space-y-6">
      <x-ui.section-header :title="'More in ' . $tag['label']" />

      <div>
        @foreach ($updates as $update)
          @include('livewire.updates.list.item', [
              'update' => $update,
              'timestampField' => 'sent_at',
              'section' => 'topic',
              'showAvatar' => true,
              'showSenderName' => true,
              'showCheckbox' => false,
              'forceRead' => false,
              'activeId' => $currentUpdateId,
          ])
        @endforeach
      </div>

      <div class="flex justify-center">
        <flux:button
          variant="filled"
          @click="$store.stackViewer.push({
            type: 'list',
            title: {{ Js::from($tag['label']) }},
            context: 'topics',
            topic: {{ Js::from($tag['key']) }},
            url: {{ Js::from($tag['url']) }}
          })"
        >
          More
        </flux:button>
      </div>
    </section>
  @endif
</div>
