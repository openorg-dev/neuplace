<div class="bg-zinc-800/20 border border-zinc-800 px-8 py-12 rounded-md cursor-pointer hover:bg-zinc-700 transition"
     wire:click="selectListItem('{{ $email['id'] }}', '{{ $sectionName ?? '' }}')"
     x-on:click="$store.emailViewer.open = true">

  {{-- Title --}}
  {{-- <h3 class="font-medium text-zinc-100 truncate {{ $email['is_read'] ? 'opacity-40' : '' }}">
    {{ $email['subject'] !== '' ? $email['subject'] : __('(no subject)') }}
  </h3> --}}

  <flux:heading size="lg">
    {{ $email['subject'] !== '' ? $email['subject'] : __('(No subject)') }}
  </flux:heading>

  <flux:text class="sm mt-3"> {{ \Carbon\Carbon::parse($email['sent_at'])->diffForHumans(null, true) }}</flux:text>

  

</div>
