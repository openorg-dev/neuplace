<section class="w-full relative">
  <x-ui.settings.card>

      {{-- Updates Policy --}}
      <x-ui.settings.row title="Updates" description="How long to keep unread or unsaved updates.">
        <x-slot:action>
          <div class="flex flex-col">
            <flux:select size="sm" wire:model.live="updates_days" class="w-full sm:w-48">
              <option value="7">1 week</option>
              <option value="14">2 weeks</option>
              <option value="30">1 month</option>
              <option value="90">3 months</option>
              <option value="0">Never</option>
            </flux:select>
            <flux:error name="updates_days" />
          </div>
        </x-slot:action>
      </x-ui.settings.row>

      {{-- Recently Read Policy --}}
      <x-ui.settings.row title="Recently read" description="How long to keep items after you read them.">
        <x-slot:action>
          <div class="flex flex-col">
            <flux:select size="sm" wire:model.live="read_days" class="w-full sm:w-48">
              <option value="7">1 week</option>
              <option value="14">2 weeks</option>
              <option value="30">1 month</option>
              <option value="90">3 months</option>
              <option value="0">Never</option>
            </flux:select>
            <flux:error name="read_days" />
          </div>
        </x-slot:action>
      </x-ui.settings.row>

      {{-- Saved Policy --}}
      <x-ui.settings.row title="Saved" description="How long to keep your saved/bookmarked items.">
        <x-slot:action>
          <div class="flex flex-col">
            <flux:select size="sm" wire:model.live="saved_days" class="w-full sm:w-48">
              <option value="7">1 week</option>
              <option value="14">2 weeks</option>
              <option value="30">1 month</option>
              <option value="90">3 months</option>
              <option value="0">Never</option>
            </flux:select>
            <flux:error name="saved_days" />
          </div>
        </x-slot:action>
      </x-ui.settings.row>

      {{-- Trash Policy --}}
      <x-ui.settings.row title="Trash" description="Time before permanently deleting items in the trash.">
        <x-slot:action>
          <div class="flex flex-col">
            <flux:select size="sm" wire:model.live="trash_days" class="w-full sm:w-48">
              <option value="7">1 week</option>
              <option value="14">2 weeks</option>
              <option value="30">1 month</option>
              <option value="90">3 months</option>
              <option value="0">Never (Manual only)</option>
            </flux:select>
            <flux:error name="trash_days" />
          </div>
        </x-slot:action>
      </x-ui.settings.row>

      {{-- Notifications --}}
      <x-ui.settings.row title="Enable notifications" description="Receive alerts when items are about to be deleted.">
        <x-slot:action>
          <div class="flex flex-col">
            <flux:switch wire:model.live="notifyCleanup" />
            <flux:error name="notifyCleanup" />
          </div>
        </x-slot:action>
      </x-ui.settings.row>

  </x-ui.settings.card>
</section>