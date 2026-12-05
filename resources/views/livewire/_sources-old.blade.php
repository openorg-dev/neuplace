<div class="w-full py-3">
  <flux:heading class="mb-3 text-zinc-400 px-3">Sources</flux:heading>
  <div x-data="{ 
        selectedSource: null,
        initialCounts: {{ json_encode($sources->pluck('unread_count', 'id')) }}
      }" 
       x-init="
               $store.unreadCounts.counts = { ...$store.unreadCounts.counts, ...initialCounts };
               $store.unreadCounts.updateUI();"
       @unread-counts-updated.window="
              console.log('Full update event received'); 
              for (const [sourceId, count] of Object.entries($event.detail.unreadCounts)) {
                  $store.unreadCounts.counts[sourceId] = count;
              }
              $store.unreadCounts.updateUI();"
       @unread-count-decremented.window="$store.unreadCounts.decrement($event.detail.sourceId)"
       @unread-count-incremented.window="$store.unreadCounts.increment($event.detail.sourceId)"
       @unread-count-single-updated.window="$store.unreadCounts.updateSingleCount($event.detail.sourceId, $event.detail.count)">
    @foreach ($sources as $source)
      <div wire:key="{{ $source->id }}-{{ Str::uuid() }}"
        data-source-id="{{ $source->id }}"
        class="source-item py-1.5 cursor-pointer transition-all duration-300 rounded-md hover:bg-white/[7%]"
        :class="{ 'bg-white/10': selectedSource === {{ $source->id }} }"
        x-on:click="selectedSource = {{ $source->id }}; $dispatch('source-selected', {id: {{ $source->id }} })">
        <div class="flex items-center justify-between px-3 ">
          <div class="flex items-center space-x-2">
            @if ($source->is_pinned)
               <x-phosphor-push-pin-simple class="w-4 h-4 text-zinc-200"/>               
            @endif
            <span class="text-sm font-base text-zinc-200">
              {{ Str::limit($source->source_name, 20, '...') }}
            </span>
          </div>
          <div x-show="$store.unreadCounts.getCount({{ $source->id }}) > 0">
            <span x-text="$store.unreadCounts.getCount({{ $source->id }})" class="text-xs"></span>
          </div>
        </div>
      </div>
    @endforeach
  </div>

  <button wire:click="testEvent" class="bg-blue-500 text-white p-2">
    Test Event
  </button>

</div>

<script @cspNonce>
  document.addEventListener('DOMContentLoaded', function() {

    const userId = @json(Auth::id());
    
    Echo.private(`sources.${userId}`)
      .listen('.source.updated', (data) => {
        Livewire.dispatch('source-updated', {
          payload: data
        });

        const sourceId = data.source?.id || data.id;
        if (sourceId) {
          Livewire.dispatch('unread-count-incremented', {
            sourceId: sourceId
          });
        }
      });
  });
</script>

{{-- <script @cspNonce>
  document.addEventListener('DOMContentLoaded', function() {

    const userId = @json(Auth::id());

    Echo.private(`sources.${userId}`)
      .listen('.source.updated', (data) => {

        const {
          status
        } = data;

        // Livewire event tetikle
        Livewire.dispatch('source-updated', {
          payload: data
        });
      })

  });
</script> --}}
