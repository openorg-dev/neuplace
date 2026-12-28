<section class="w-full relative">
  <x-ui.settings.card :bare="$bare">

      {{-- Clean Subjects --}}
      <x-ui.settings.row :divided="$bare" title="Clean subjects" description='Remove decorative emoji at the start or end of update titles, and prefixes like "Re:" and "Fwd:".'>
        <x-slot:action>
          {{-- Turning on is confirmed first: the switch must not move until then. Flux toggles
               ui-switch on its own click / Enter keydown / Space keyup, so those are stopped here
               in the capture phase (before they reach the switch) and the modal opens instead.
               Turning off goes through wire:model.live as usual. --}}
          <div class="flex flex-col"
            x-data="{
              askBeforeEnabling(event) {
                if ($wire.clean_subjects) return;
                event.preventDefault();
                event.stopPropagation();
                $wire.$set('showCleanSubjectsModal', true, false);
              }
            }"
            x-on:click.capture="askBeforeEnabling($event)"
            x-on:keydown.enter.capture="askBeforeEnabling($event)"
            x-on:keyup.space.capture="askBeforeEnabling($event)">
            <flux:switch wire:model.live="clean_subjects" />
            <flux:error name="clean_subjects" />
          </div>
        </x-slot:action>
      </x-ui.settings.row>

      {{-- Auto-Read Policy --}}
      <x-ui.settings.row title="Automatic inbox cleanup" description="Automatically mark updates as read after a selected time period.">
        <x-slot:action>
          <div class="flex flex-col">
            <flux:select size="sm" wire:model.live="auto_read_days" class="w-full sm:w-48">
              <option value="3">3 days</option>
              <option value="7">1 week</option>
              <option value="14">2 weeks</option>
              <option value="30">1 month</option>
              <option value="0">Never</option>
            </flux:select>
            <flux:error name="auto_read_days" />
          </div>
        </x-slot:action>
      </x-ui.settings.row>

  </x-ui.settings.card>

  {{-- Confirmation: turning on also rewrites existing titles --}}
  <flux:modal wire:model="showCleanSubjectsModal" class="max-w-md">
    <div class="space-y-6">
      <div>
        <flux:heading size="lg">Clean update titles</flux:heading>
        <flux:description>
          This applies to your existing updates as well as new ones.
        </flux:description>
      </div>

      <div class="p-4 bg-zinc-800/50 rounded-xl space-y-2 border border-zinc-700/50">
        <div class="flex gap-3">
          <x-phosphor-sparkle class="size-6 text-zinc-500 flex-shrink-0" />
          <div>
            <p class="font-medium text-sm text-zinc-100">Titles get tidier</p>
            <p class="text-sm text-zinc-500">Decorative emoji at the start or end of titles and prefixes like "Re:" and "Fwd:" are removed. Emoji inside a sentence are kept.</p>
          </div>
        </div>
        <div class="flex gap-3">
          <x-phosphor-arrow-counter-clockwise class="size-6 text-zinc-500 flex-shrink-0" />
          <div>
            <p class="font-medium text-sm text-zinc-100">This can't be undone</p>
            <p class="text-sm text-zinc-500">Turning the setting off later keeps new titles as they arrive, but won't bring back what was removed.</p>
          </div>
        </div>
      </div>

      <div class="flex justify-end gap-2">
        <flux:button wire:click="cancelCleanSubjects" variant="ghost">Cancel</flux:button>
        <flux:button wire:click="confirmCleanSubjects" variant="primary">Clean my updates</flux:button>
      </div>
    </div>
  </flux:modal>
</section>
