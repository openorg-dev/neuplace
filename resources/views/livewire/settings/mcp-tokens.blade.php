<div class="flex flex-col gap-6">
  <x-ui.settings.group>
    <x-ui.settings.group-title>{{ __('MCP access') }}</x-ui.settings.group-title>

    @if ($createdSecret)
      <x-ui.settings.card type="success">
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
      </x-ui.settings.card>
    @endif

    <x-ui.settings.card>
      <x-ui.settings.row
        :title="__('Read-only MCP tokens')"
        :description="__('Let AI agents read items from selected topics over the Model Context Protocol.')"
      >
        <x-slot:action>
          <flux:modal.trigger name="mcp-create-token">
            <flux:button size="sm" variant="primary">{{ __('Create token') }}</flux:button>
          </flux:modal.trigger>
        </x-slot:action>
      </x-ui.settings.row>

      @foreach ($tokens as $token)
        <x-ui.settings.row :title="$token->name">
          <x-slot:titleSuffix>
            <flux:badge size="sm" color="zinc" inset="top bottom" class="font-mono">
              ••••{{ $token->last_four }}
            </flux:badge>
            @if ($token->expires_at && $token->expires_at->isPast())
              <flux:badge size="sm" color="red" inset="top bottom">{{ __('Expired') }}</flux:badge>
            @endif
          </x-slot:titleSuffix>

          <x-slot:descriptionSlot>
            <div class="flex flex-wrap items-center gap-2">
              @foreach ($token->topics ?? [] as $topicKey)
                @php($label = $vocabulary->tagLabel($topicKey))
                @if ($label)
                  <flux:badge size="sm" color="zinc" inset="top bottom">{{ $label }}</flux:badge>
                @endif
              @endforeach
              @if ($token->include_email_text)
                <flux:badge size="sm" color="amber" inset="top bottom">{{ __('Email text') }}</flux:badge>
              @endif
            </div>
            <flux:text variant="subtle">
              {{ __('Created :date', ['date' => $token->created_at?->diffForHumans()]) }}
              ·
              @if ($token->last_used_at)
                {{ __('Last used :date', ['date' => $token->last_used_at->diffForHumans()]) }}
              @else
                {{ __('Never used') }}
              @endif
              @if ($token->expires_at)
                · {{ __('Expires :date', ['date' => $token->expires_at->toDateString()]) }}
              @endif
            </flux:text>
          </x-slot:descriptionSlot>

          <x-slot:action>
            <flux:button
              size="sm"
              variant="danger"
              wire:click="revokeToken({{ $token->id }})"
              wire:confirm="{{ __('Revoke this token? Any client using it will immediately lose access.') }}"
            >
              {{ __('Revoke') }}
            </flux:button>
          </x-slot:action>
        </x-ui.settings.row>
      @endforeach
    </x-ui.settings.card>
  </x-ui.settings.group>

  <flux:modal name="mcp-create-token" class="max-w-lg">
    <form wire:submit="createToken" class="flex flex-col gap-6">
      <div>
        <flux:heading size="lg">{{ __('Create MCP token') }}</flux:heading>
        <flux:subheading>
          {{ __('Choose a name, expiration, and the topics this token can read.') }}
        </flux:subheading>
      </div>

      <flux:field>
        <flux:label>{{ __('Token name') }}</flux:label>
        <flux:input wire:model="name" placeholder="{{ __('e.g. Weekly digest') }}" required maxlength="80" />
        <flux:error name="name" />
      </flux:field>

      <flux:field>
        <flux:label>{{ __('Expiration') }}</flux:label>
        <flux:select wire:model="expiry">
          <option value="30">{{ __('30 days') }}</option>
          <option value="90">{{ __('90 days') }}</option>
          <option value="365">{{ __('365 days') }}</option>
          <option value="never">{{ __('Never') }}</option>
        </flux:select>
        <flux:error name="expiry" />
      </flux:field>

      <flux:field>
        <flux:label>{{ __('Topics') }}</flux:label>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-2 max-h-64 overflow-y-auto py-2">
          @foreach ($availableTopics as $topicKey => $topicMeta)
            <flux:checkbox
              wire:model="selectedTopics"
              :value="$topicKey"
              :label="$topicMeta['label'] ?? $topicKey"
            />
          @endforeach
        </div>
        <flux:error name="selectedTopics" />
      </flux:field>

      <flux:field variant="inline">
        <flux:checkbox wire:model="includeEmailText" />
        <flux:label>{{ __('Include email text') }}</flux:label>
        <flux:description>{{ __('Off: agents get only the title of email items. Video and post descriptions are always included.') }}</flux:description>
      </flux:field>

      <div class="flex justify-end gap-2">
        <flux:modal.close>
          <flux:button variant="ghost">{{ __('Cancel') }}</flux:button>
        </flux:modal.close>
        <flux:button type="submit" variant="primary">{{ __('Create token') }}</flux:button>
      </div>
    </form>
  </flux:modal>
</div>
