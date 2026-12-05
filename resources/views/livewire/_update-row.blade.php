<div class="w-full cursor-pointer  hover:bg-white/[7%]" wire:click="selectListItem({{ $email['id'] }})" x-on:click="$store.emailViewer.open = true">
 
  <div x-data="{ hover: false }" @mouseenter="hover = true" @mouseleave="hover = false"
    class="py-4 px-1 flex justify-between items-center group">

    <div class="flex flex-col md:flex-row md:items-center space-x-3">
      <div>
        <x-phosphor-bookmark-simple class="w-4 h-4 text-zinc-200"/>       
      </div>
      <div 
        class="flex flex-col lg:flex-row lg:items-center {{ $email['is_read'] ? 'opacity-40' : null }}">
        <x-email.subject :text="$email['subject']" />
      </div>
    </div>
 
    <div class="flex items-center space-x-3">
      <div class="text-xs text-gray-400 whitespace-nowrap">
        {{ \Carbon\Carbon::parse($email['sent_at'])->diffForHumans(null, true) }}
      </div>
    </div>
  </div>

  <flux:separator variant="subtle"/>
</div>
