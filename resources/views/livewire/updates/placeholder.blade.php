<div wire:init="loadData">
  <x-ui.page.sections>
    <x-ui.page.header title="Updates" />

    {{-- 🌌 Source Spotlight Skeleton --}}
    <section class="flex flex-col">
      <x-ui.section-header title="Spotlight" />
      <div class="space-y-1">
        @for ($i = 0; $i < 2; $i++)
          @include('livewire.updates.list.item-skeleton')
        @endfor
      </div>
    </section>

    {{-- 🌌 Watchlist Skeleton --}}
    <section class="flex flex-col">
      <x-ui.section-header title="Watchlist" />
      <div class="space-y-1">
        @for ($i = 0; $i < 3; $i++)
          @include('livewire.updates.list.item-skeleton')
        @endfor
      </div>
    </section>

    {{-- 🌌 Today's Activity Section Skeleton --}}
    <section class="flex flex-col">
      <x-ui.section-header title="Today's activity" />
      <div class="space-y-1">
        @for ($i = 0; $i < 6; $i++)
          @include('livewire.updates.list.item-skeleton')
        @endfor
      </div>
    </section>

  </x-ui.page.sections>
</div>