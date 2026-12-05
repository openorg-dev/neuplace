<x-layouts.updates.layout heading="{{ $heading }}">
  <div x-data x-init="$watch('$store.emailViewer.open', value => {
      if (!value) {
          queueMicrotask(() => Livewire.dispatch('closeEmail'))
      }
  })">

    <div class="mb-12 space-y-6">
      {{-- <flux:heading>Today</flux:heading> --}}
      @if (count($updatesToday))
        <div>
          @foreach ($updatesToday as $email)
            @include('livewire.update-row', ['email' => $email])
          @endforeach
        </div>
      @else
        <p class="text-sm text-stone-400">No recent update</p>
      @endif
    </div>

    {{-- offcanvas --}}
    @include('partials.email-offcanvas')

  </div>
</x-layouts.updates.layout>


<script @cspNonce>
  window.dispatchEvent(
    new CustomEvent('source.updated', {
      detail: {
        userId: 1,
        source: {
          id: 5,
          source_name: 'Frontend Test Source',
          unread_count: 4,
          latest_email_at: new Date().toISOString(),
          is_pinned: null
        }
      }
    })
  );
</script>
