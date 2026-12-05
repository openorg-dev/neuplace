<x-layouts.app :title="__('Dashboard')">

  @notOnboarded
    {{-- Loading placeholder --}}
    <div role="status" class="space-y-4  animate-pulse dark:divide-zinc-700">
      <flux:heading class="mb-6 text-zinc-300">Your updates will appear here...</flux:heading>
      @for ($i = 0; $i < 5; $i++)
        <div class="flex items-center justify-between pt-4 opacity-{{ 100 - $i * 15 }}">
          <div>
            <div class="h-2.5 bg-zinc-300 rounded-full dark:bg-zinc-600 w-24 mb-2.5"></div>
            <div class="w-32 h-2 bg-zinc-200 rounded-full dark:bg-zinc-700"></div>
          </div>
          <div class="h-2.5 bg-zinc-300 rounded-full dark:bg-zinc-700 w-8"></div>
        </div>
      @endfor
    </div>
  @endnotOnboarded


  @onboarded
    {{-- <livewire:updates /> --}}
  @endonboarded

</x-layouts.app>
