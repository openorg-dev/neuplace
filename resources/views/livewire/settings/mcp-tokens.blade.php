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

    <x-ui.settings.card>
      <x-ui.settings.row
        :title="__('Read-only MCP tokens')"
        :description="__('Let AI agents read items from selected collections over the Model Context Protocol.')"
      >
        <x-slot:action>
          @php
            $createLayer = [
                'type' => 'list',
                'overlay' => true,
                'title' => __('Create MCP token'),
                'url' => route('settings.mcp-tokens.create'),
                'historyPath' => '/settings/mcp-tokens/create',
            ];
          @endphp
          <flux:button
            size="sm"
            variant="primary"
            x-on:click="$store.stackViewer.push({ ...{{ Js::from($createLayer) }}, uniqueKey: 'layer-mcp-token-' + Math.random().toString(36).slice(2, 10) })"
          >
            {{ __('Create token') }}
          </flux:button>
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
              @php
                $editLayer = [
                    'type' => 'list',
                    'overlay' => true,
                    'title' => __('Edit MCP token'),
                    'url' => route('settings.mcp-tokens.edit', $token->id),
                    'historyPath' => "/settings/mcp-tokens/{$token->id}/edit",
                ];
              @endphp
              <flux:button
                size="sm"
                variant="ghost"
                x-on:click="$store.stackViewer.push({ ...{{ Js::from($editLayer) }}, uniqueKey: 'layer-mcp-token-' + Math.random().toString(36).slice(2, 10) })"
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
</div>
