<div class="space-y-12 w-full mt-4 lg:mt-8">

  <div class="w-full border-b border-white/5 py-8">
    <div class="max-w-8xl mx-auto px-8">
      <x-ui.section-header title="New Discoveries" margin-bottom="mb-0" class="tracking-tight" />
    </div>
  </div>

  <div class="max-w-8xl mx-auto px-8">

    @include('livewire.sources.partials.group-section', [
      'title' => 'Discovered Sources',
      'description' => 'New signals detected in the last 24 hours from your sync activity.',
      'items' => $sources,
      'color' => 'blue',
      'count' => count($sources),
      'isSpotlight' => false,
    ])

  </div>


</div>