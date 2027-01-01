<div>
  @if ($missing)
    <x-ui.settings.card>
      <x-ui.settings.row
        :title="__('This token no longer exists')"
        :description="__('It may have been revoked. Create a new one in Settings.')"
      />
    </x-ui.settings.card>
  @elseif ($created)
    <div class="flex flex-col gap-6">
      <x-ui.settings.card type="success">
        @if ($createdSecret)
          <x-ui.settings.row
            type="success"
            :title="__('Token created')"
            :description="__('Copy this token now. You will not be able to see it again.')"
          >
            <x-slot:descriptionSlot>
              @php
                $claudeCmd = 'claude mcp add --transport http neuplace ' . $mcpEndpoint . ' --header "Authorization: Bearer ' . $createdSecret . '"';
              @endphp
              <div class="mt-2 flex flex-col gap-2" x-data="{ copiedToken: false, copiedCmd: false, token: @js($createdSecret), cmd: @js($claudeCmd) }">
                <div class="flex items-center gap-2">
                  <flux:input readonly value="{{ $createdSecret }}" class="font-mono" />
                  <flux:button
                    size="sm"
                    variant="filled"
                    x-on:click="navigator.clipboard?.writeText(token).then(() => { copiedToken = true; setTimeout(() => copiedToken = false, 2000) })"
                  >
                    <span x-show="!copiedToken">{{ __('Copy') }}</span>
                    <span x-show="copiedToken" x-cloak>{{ __('Copied') }}</span>
                  </flux:button>
                </div>

                <div class="flex items-center gap-2">
                  <flux:input readonly value="{{ $claudeCmd }}" class="font-mono" />
                  <flux:button
                    size="sm"
                    variant="filled"
                    x-on:click="navigator.clipboard?.writeText(cmd).then(() => { copiedCmd = true; setTimeout(() => copiedCmd = false, 2000) })"
                  >
                    <span x-show="!copiedCmd">{{ __('Copy command') }}</span>
                    <span x-show="copiedCmd" x-cloak>{{ __('Copied') }}</span>
                  </flux:button>
                </div>
              </div>
            </x-slot:descriptionSlot>
          </x-ui.settings.row>
        @else
          <x-ui.settings.row
            type="success"
            :title="__('Token created')"
          />
        @endif
      </x-ui.settings.card>

      <div>
        <flux:button variant="primary" x-on:click="$dispatch('close-panel')">
          {{ __('Done') }}
        </flux:button>
      </div>
    </div>
  @else
    <form wire:submit="saveToken" class="flex flex-col gap-10">
      <x-ui.settings.group>
        <x-ui.settings.card>
          <x-ui.settings.row :title="__('Token name')">
            <x-slot:action>
              <div class="w-full sm:w-80 flex flex-col gap-2">
                <flux:input wire:model="name" placeholder="{{ __('e.g. Weekly digest') }}" required maxlength="80" />
                <flux:error name="name" />
              </div>
            </x-slot:action>
          </x-ui.settings.row>

          @if (! $editingTokenId)
            <x-ui.settings.row :title="__('Expiration')">
              <x-slot:action>
                <div class="w-full sm:w-48 flex flex-col gap-2">
                  <flux:select wire:model="expiry">
                    <option value="30">{{ __('30 days') }}</option>
                    <option value="90">{{ __('90 days') }}</option>
                    <option value="365">{{ __('365 days') }}</option>
                    <option value="never">{{ __('Never') }}</option>
                  </flux:select>
                  <flux:error name="expiry" />
                </div>
              </x-slot:action>
            </x-ui.settings.row>
          @endif
        </x-ui.settings.card>
      </x-ui.settings.group>

      <x-ui.settings.group>
        <x-ui.settings.group-title>{{ __('Lists') }}</x-ui.settings.group-title>
        <x-ui.settings.card>
          <div class="px-6 py-4 flex flex-col gap-4">
            @foreach ($fixedCollections as $collectionKey => $collectionLabel)
              {{-- Field and label by hand: a checkbox with :label adds its own copy of the error. --}}
              <flux:field variant="inline">
                <flux:checkbox wire:model="selectedCollections" :value="$collectionKey" />
                <flux:label>{{ __($collectionLabel) }}</flux:label>
                @if ($collectionKey === \App\Models\McpToken::COLLECTION_ALL)
                  <flux:description>{{ __('Shares every update from sources you have not muted. Gmail items only if you include them below.') }}</flux:description>
                @endif
              </flux:field>
            @endforeach
          </div>
        </x-ui.settings.card>
      </x-ui.settings.group>

      <x-ui.settings.group>
        <x-ui.settings.group-title>{{ __('Topics') }}</x-ui.settings.group-title>
        <x-ui.settings.card>
          <div class="px-6 py-4">
            @if ($autoTaggingEnabled)
              <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-2">
                @foreach ($availableTopics as $topicKey => $topicMeta)
                  <flux:field variant="inline">
                    <flux:checkbox wire:model="selectedCollections" :value="$topicKey" />
                    <flux:label>{{ $topicMeta['label'] ?? $topicKey }}</flux:label>
                  </flux:field>
                @endforeach
              </div>
            @else
              <flux:text variant="subtle">{{ __('Turn on auto-tagging in AI settings to share topics.') }}</flux:text>
            @endif
          </div>
        </x-ui.settings.card>
      </x-ui.settings.group>

      <x-ui.settings.group>
        <x-ui.settings.group-title>{{ __('Gmail') }}</x-ui.settings.group-title>
        <x-ui.settings.card>
          <div class="px-6 py-4 flex flex-col gap-4">
            <flux:field variant="inline">
              <flux:checkbox wire:model.live="includeGmail" />
              <flux:label>{{ __('Include Gmail updates') }}</flux:label>
              <flux:description>{{ __('Shares the subject and sender name of Gmail items, never the email text. Off: only feeds and YouTube.') }}</flux:description>
            </flux:field>

            @if ($includeGmail)
              <flux:field variant="inline">
                <flux:checkbox wire:model="gmailConsent" />
                <flux:label>{{ __('I agree to share these with my assistant') }}</flux:label>
                <flux:description>{{ __('Your assistant sends them to its AI provider. Turn this on only if that provider does not train its models on your data.') }}</flux:description>
                <flux:error name="gmailConsent" />
              </flux:field>
            @endif

            <flux:text variant="subtle">{{ __('What your assistant reads is sent to its AI provider.') }}</flux:text>
          </div>
        </x-ui.settings.card>
      </x-ui.settings.group>

      {{-- Covers lists and topics; kept by the button so it is in view when saving fails. --}}
      <div class="flex flex-col items-start gap-2">
        <flux:error name="selectedCollections" />
        <flux:button type="submit" variant="primary">
          {{ $editingTokenId ? __('Save changes') : __('Create token') }}
        </flux:button>
      </div>
    </form>
  @endif
</div>
