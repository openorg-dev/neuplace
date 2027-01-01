<div class="flex flex-col gap-6">
  <x-ui.settings.group>
    <x-ui.settings.group-title>{{ __('MCP access') }}</x-ui.settings.group-title>

    @if ($showHttpsWarning)
      <x-ui.settings.card type="warning">
        <x-ui.settings.row
          type="warning"
          :description="__('This address is not encrypted. Use HTTPS when you connect from another device.')"
        />
      </x-ui.settings.card>
    @endif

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
        :description="__('Let AI agents read items from selected collections over the Model Context Protocol.')"
      >
        <x-slot:action>
          <flux:button size="sm" variant="primary" wire:click="startCreate">{{ __('Create token') }}</flux:button>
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
            @php
              $tokenCollections = is_array($token->collections) ? $token->collections : [];
              $hasPausedTopics = false;
              $hasRemovedTopics = false;
            @endphp
            <div class="flex flex-wrap items-center gap-2">
              @foreach ($tokenCollections as $collectionKey)
                @php
                  $isValidFixed = is_string($collectionKey) && in_array($collectionKey, \App\Models\McpToken::FIXED_COLLECTIONS, true);
                  $isValidTopic = is_string($collectionKey) && $vocabulary->isValidTopic($collectionKey);
                  $label = ($isValidFixed || $isValidTopic) ? \App\Models\McpToken::collectionLabel($collectionKey, $vocabulary) : null;
                  if ($isValidTopic && ! $autoTaggingEnabled) {
                      $hasPausedTopics = true;
                  }
                  if (! $isValidFixed && ! $isValidTopic) {
                      $hasRemovedTopics = true;
                  }
                @endphp
                @if ($label)
                  <flux:badge size="sm" color="zinc" inset="top bottom">{{ __($label) }}</flux:badge>
                @endif
              @endforeach
              @if ($hasPausedTopics)
                <flux:badge size="sm" color="amber" inset="top bottom">{{ __('Topics paused: auto-tagging is off') }}</flux:badge>
              @endif
              @if ($hasRemovedTopics)
                <flux:badge size="sm" color="zinc" inset="top bottom">{{ __('Removed topic') }}</flux:badge>
              @endif
              @if ($token->includesGmail())
                <flux:badge size="sm" color="amber" inset="top bottom">{{ __('Gmail') }}</flux:badge>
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
            <div class="flex items-center gap-2">
              <flux:button
                size="sm"
                variant="ghost"
                wire:click="editToken({{ $token->id }})"
              >
                {{ __('Edit') }}
              </flux:button>
              <flux:button
                size="sm"
                variant="danger"
                wire:click="revokeToken({{ $token->id }})"
                wire:confirm="{{ __('Revoke this token? Any client using it will immediately lose access.') }}"
              >
                {{ __('Revoke') }}
              </flux:button>
            </div>
          </x-slot:action>
        </x-ui.settings.row>
      @endforeach
    </x-ui.settings.card>
  </x-ui.settings.group>

  <flux:modal name="mcp-create-token" class="max-w-lg">
    <form wire:submit="saveToken" class="flex flex-col gap-6">
      <div>
        <flux:heading size="lg">
          {{ $editingTokenId ? __('Edit MCP token') : __('Create MCP token') }}
        </flux:heading>
        <flux:subheading>
          {{ $editingTokenId
              ? __('Update the name, collections, and Gmail access for this token.')
              : __('Choose a name, expiration, and the collections this token can read.') }}
        </flux:subheading>
      </div>

      <flux:field>
        <flux:label>{{ __('Token name') }}</flux:label>
        <flux:input wire:model="name" placeholder="{{ __('e.g. Weekly digest') }}" required maxlength="80" />
        <flux:error name="name" />
      </flux:field>

      @if (! $editingTokenId)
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
      @endif

      <flux:field>
        <flux:label>{{ __('Lists') }}</flux:label>
        <div class="flex flex-col gap-2 py-2">
          @foreach ($fixedCollections as $collectionKey => $collectionLabel)
            @if ($collectionKey === \App\Models\McpToken::COLLECTION_ALL)
              <flux:field variant="inline">
                <flux:checkbox wire:model="selectedCollections" :value="$collectionKey" />
                <flux:label>{{ __($collectionLabel) }}</flux:label>
                <flux:description>{{ __('Shares every update from sources you have not muted. Gmail items only if you include them below.') }}</flux:description>
              </flux:field>
            @else
              <flux:checkbox
                wire:model="selectedCollections"
                :value="$collectionKey"
                :label="__($collectionLabel)"
              />
            @endif
          @endforeach
        </div>
      </flux:field>

      <flux:field>
        <flux:label>{{ __('Topics') }}</flux:label>
        @if ($autoTaggingEnabled)
          <div class="grid grid-cols-1 sm:grid-cols-2 gap-2 max-h-64 overflow-y-auto py-2">
            @foreach ($availableTopics as $topicKey => $topicMeta)
              <flux:checkbox
                wire:model="selectedCollections"
                :value="$topicKey"
                :label="$topicMeta['label'] ?? $topicKey"
              />
            @endforeach
          </div>
        @else
          <flux:text variant="subtle">{{ __('Turn on auto-tagging in AI settings to share topics.') }}</flux:text>
        @endif
        <flux:error name="selectedCollections" />
      </flux:field>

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

      <div class="flex justify-end gap-2">
        <flux:modal.close>
          <flux:button variant="ghost">{{ __('Cancel') }}</flux:button>
        </flux:modal.close>
        <flux:button type="submit" variant="primary">
          {{ $editingTokenId ? __('Save changes') : __('Create token') }}
        </flux:button>
      </div>
    </form>
  </flux:modal>
</div>
