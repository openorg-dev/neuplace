{{-- "New items available" chip shared by Pulse and Spotlight. The caller passes the wire:click that swaps the list. --}}
<div {{ $attributes->merge(['class' => 'flex items-center gap-2 px-3 py-1.5 rounded-full bg-amber-500/10 border border-amber-500/20 text-amber-400 text-xs cursor-pointer hover:bg-blue-500/20 transition-all shadow-sm']) }}>
  {{ __('New items available') }}
  <span class="opacity-60">· {{ __('Refresh list') }}</span>
</div>
