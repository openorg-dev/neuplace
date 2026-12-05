<div>
  <div wire:key="update-{{ $update['id'] }}-list-item" x-data="updateItem(
      {{ $update['id'] }}, {{ $update->read_at ? 'true' : 'false' }},
      @js($forceRead)
  )"
    class="group flex items-center justify-between hover:bg-zinc-600/5 py-4 px-4 rounded-md"
    :class="{
  ' ring-1 ring-zinc-400/50': selected,
  'hover:bg-zinc-600/5': !selected
}"
    >
    <div class="flex items-center">

      <div class="w-[40px]">
          <flux:checkbox 
            x-on:change.debounce250="$wire.dispatch(`ui.select.item.toggle`, { type: `update`, id: {{ $update['id'] }},  checked: !!$event.target.checked });" 
            />
        </div>
      
      <div wire:click="selectListItem({{ $update['id'] }})" x-on:click="if (forceRead) markRead()"
        class="flex cursor-pointer items-center gap-2 flex-1">

        

        <div class="flex flex-col gap-3 lg:flex-row lg:items-center flex-1" :class="{ 'opacity-50': read && forceRead }">

          @if ($showAvatar || $showSenderName)
            <div class="flex items-center gap-4">
              @if ($showAvatar)
                <x-avatar :name="$update->source->source_name" :domain="$update->source->primary_domain" size="sm"
                  :wire:key="'avatar-' . $update->source->primary_domain" />
              @endif
              @if ($showSenderName)
                <flux:heading>
                  {{ $update->source_name }}
                </flux:heading>
              @endif
            </div>
          @endif

          <flux:text>
            {{ $update['subject'] }}
          </flux:text>
        </div>
      </div>
    </div>

    <div class="flex items-center gap-2">
      <flux:text class="text-xs" variant="subtle">
        {{ \Carbon\Carbon::parse($update[$timestampField])->timezone(auth()->user()->timezone)->diffForHumans() }}
      </flux:text>
      <div class="flex items-center">
        <livewire:reminder-toggle variant="ghost" size="sm" :email-id="$update->id" :wire:key="'remider-'.$update->id" />
      </div>
    </div>
  </div>

  <flux:separator variant="subtle" />
</div>

<script @cspNonce>
  window.updateItem = function(id, initiallyRead, forceRead) {
    return {
      id,
      read: initiallyRead,
      forceRead,
      selected: false,
      
      markRead() {
        this.read = true;
      },
      init() {

        // Listen for SelectionManager updates
        Livewire.on('ui.selection.updated', ({
          selected
        }) => {
          this.selected = selected.update?.includes(this.id) ?? false;
        });

        Livewire.on('ui.selection.cleared', () => {
          this.selected = false;
        });

        Livewire.on('business.email.status.changed', (data) => {
          if (data.emailId === this.id && data.action === 'read') {
            this.read = true;
          }
        });
      }
    }
  }
</script>
