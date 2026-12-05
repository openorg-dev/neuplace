@extends('layouts.app')

@section('content')
    <div class="flex">
        <aside class="w-60">
            <flux:navlist variant="outline">
                <flux:navlist.item :href="route('today')" :current="request()->routeIs('today')" wire:navigate>
                    Today
                </flux:navlist.item>
                <flux:navlist.item :href="route('feeds')" :current="request()->routeIs('feeds')" wire:navigate>
                    Feeds
                </flux:navlist.item>

                @foreach (\App\Models\Source::all() as $s)
                    <flux:navlist.item 
                        :href="route('sources.show', $s->id)" 
                        :current="request()->routeIs('sources.show') && request()->route('source')->id == $s->id" 
                        wire:navigate
                    >
                        {{ $s->source_name }}
                    </flux:navlist.item>
                @endforeach
            </flux:navlist>
        </aside>

        <main class="flex-1 p-4">
            <h1 class="text-xl font-bold">{{ $source->source_name }}</h1>
            <p>ID: {{ $source->id }}</p>
            {{-- Buraya Livewire component veya detaylar ekleyebilirsin --}}
        </main>
    </div>
@endsection
