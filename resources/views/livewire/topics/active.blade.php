{{-- Renders nothing when empty; reports state to the outer aside shell. --}}
<div class="w-full">
  <div class="hidden" wire:key="{{ $keyPrefix }}active-tags-state-{{ count($tags) > 0 ? 'full' : 'empty' }}"
    x-init="$dispatch('aside-widget-has-items', { key: 'top_topics', hasItems: {{ count($tags) > 0 ? 'true' : 'false' }} })"></div>

  @if (count($tags) > 0)
    <x-ui.aside.group>
      @foreach ($tags as $tag)
        <div class="w-full" wire:key="{{ $keyPrefix }}active-topic-{{ $tag['key'] }}">
          <x-ui.aside.item
            click="$store.stackViewer.push({
              type: 'list',
              title: {{ Js::from($tag['label']) }},
              context: 'topics',
              topic: {{ Js::from($tag['key']) }},
              url: {{ Js::from(route('topics.viewer', $tag['key'])) }}
            })"
          >
            <x-slot:leading>
              <x-topics.avatar :topic="$tag['key']" size="aside" />
            </x-slot:leading>

            {{-- Narrow aside: cap at 18 chars and omit unread counts. --}}
            <span title="{{ $tag['label'] }}">{{ Str::limit($tag['label'], 18) }}</span>
          </x-ui.aside.item>
        </div>
      @endforeach
    </x-ui.aside.group>
  @endif
</div>
