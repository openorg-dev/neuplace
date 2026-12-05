<div class="space-y-2">

  <div x-show="$store.overlay.loading" x-cloak x-transition.opacity class="space-y-4 p-4 absolute left-4 top-12">
    <template x-for="i in 6" :key="i">
      <div class="flex gap-4 animate-pulse">
        <div class="h-10 w-10 rounded-full bg-zinc-700/40 shrink-0"></div>

        <div class="flex-1 space-y-2">
          <div class="h-3 bg-zinc-700/40 rounded w-3/4"></div>
          <div class="h-2 bg-zinc-700/30 rounded w-1/2"></div>
          <div class="flex gap-2 pt-1">
            <div class="h-2 bg-zinc-700/20 rounded w-20"></div>
            <div class="h-2 bg-zinc-700/20 rounded w-14"></div>
          </div>
        </div>
      </div>
    </template>
  </div>


  {{-- EMPTY STATE --}}
  <header x-show="!$store.overlay.loading && !$store.overlay.hasUpdates" x-cloak x-transition.opacity
    class="mb-12 mt-6 pl-3">
    <flux:text variant="subtle" class="text-sm italic px-4">
      No unread messages 🎉
    </flux:text>
  </header>

  <div x-show="!$store.overlay.loading && $store.overlay.hasUpdates" x-cloak x-transition.opacity
    class="mb-12 mt-6 pl-3">
    {{-- SOURCE HEADER --}}
    @if (!empty($source))
      <header class="mb-12 mt-12 flex items-center gap-4 pl-4">
        {{-- <livewire:sources.actions.favorite-toggle :sourceId="$source['id']" :isFavorite="$source['is_favorite']"
          size="base" variant="ghost" /> --}}
        <x-sources.meta size="md" :name="$source['name']" :domain="$source['domain']"
          :id="$source['id']" showDomain="false" editable :isNew="$source['is_new'] ?? false" />
      </header>
    @endif

    {{-- UPDATES --}}
    @foreach ($updates as $update)
      <div wire:key="update-{{ $update['id'] }}" wire:click="selectListItem({{ $update['id'] }}, '{{ $sectionName ?? '' }}')"
        class="flex items-center justify-between gap-4 px-4 py-2 rounded-md hover:bg-zinc-700/30">
        <div class="flex-1 flex items-center gap-4">
          <livewire:updates.actions.save-toggle variant="ghost" size="sm" :updateId="$update['id']"
            :isSaved="$update['saved_at'] ? true : false" :wire:key="'reminder-'.$update['id']" />

          <flux:text>
            {{ $update['subject'] }}
          </flux:text>
        </div>

        <flux:text variant="subtle" class="text-xs">
          {{ \Carbon\Carbon::parse($update['sent_at'])->diffForHumans() }}
        </flux:text>
      </div>
    @endforeach
  </div>





  @include('livewire.updates.viewer')
</div>