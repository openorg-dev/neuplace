<section class="w-full relative" x-data="{ connecting: null }" x-on:ai-connecting.window="connecting = $event.detail">
  {{-- Visible content only: the modals below sit outside the gap so they add no space. --}}
  <div class="flex flex-col gap-4">
  @unless ($anyConfigured)
    <flux:text>
      Connect a provider to describe your sources by topic and kind. You only need one.
    </flux:text>
  @endunless

  <x-ui.settings.card>
    @foreach ($providers as $item)
      @php
        $provider = $item['enum'];
        $value = $item['value'];
        $label = $item['label'];
        $state = $item['state'];
        $isSetUp = $item['isSetUp'];
        $status = $item['status'];
        $problem = $item['problem'];
        $result = $item['result'];

        $badgeColor = null;
        if ($state['active'] && $isSetUp) {
            if ($state['undecryptable'] || $status === \App\Enums\AiConnectionStatus::Failed) {
                $badgeColor = 'red';
            } elseif ($status === \App\Enums\AiConnectionStatus::Healthy) {
                $badgeColor = 'emerald';
            } else {
                $badgeColor = 'zinc';
            }
        }

        $setupDescription = $provider === \App\Enums\AiProvider::Gemini
            ? "Google's models, with your API key."
            : 'Models on your own server.';
      @endphp

      <x-ui.settings.row :title="$label" wire:key="ai-row-{{ $value }}">
        <x-slot:titleSuffix>
          @if ($badgeColor !== null)
            <flux:badge size="sm" :color="$badgeColor" inset="top bottom">In use</flux:badge>
          @endif
          @if (! $isSetUp)
            <span x-show="connecting === '{{ $value }}'" x-cloak>
              <flux:icon.loading class="size-4 text-zinc-500 dark:text-zinc-400" />
            </span>
          @else
            <span wire:loading wire:target="useProvider('{{ $value }}')">
              <flux:icon.loading class="size-4 text-zinc-500 dark:text-zinc-400" />
            </span>
          @endif
        </x-slot:titleSuffix>

        <x-slot:descriptionSlot>
          @if (! $isSetUp)
            <flux:text variant="subtle">{{ $setupDescription }}</flux:text>
            <div x-show="connecting === '{{ $value }}'" x-cloak>
              <flux:text variant="subtle" class="mt-2">Connecting... This can take up to a minute.</flux:text>
            </div>
            @if ($result !== null)
              <div x-show="connecting !== '{{ $value }}'">
                <flux:text color="red" class="mt-2">{{ $result['message'] }}</flux:text>
              </div>
            @endif
          @else
            <flux:text variant="subtle" class="font-mono">{{ $state['model'] }}</flux:text>
            @if ($state['origin'] === 'env')
              <flux:text variant="subtle" class="mt-2">Uses the API key in your .env file.</flux:text>
            @endif

            <div wire:loading wire:target="testConnection('{{ $value }}')">
              <flux:text variant="subtle" class="mt-2">Testing...</flux:text>
            </div>
            <div wire:loading wire:target="useProvider('{{ $value }}')">
              <flux:text variant="subtle" class="mt-2">
                {{ $provider->requiresUrl() ? 'Switching... This can take up to a minute.' : 'Switching...' }}
              </flux:text>
            </div>
            <div wire:loading.remove wire:target="testConnection('{{ $value }}'), useProvider('{{ $value }}')">
              @if ($state['undecryptable'])
                <flux:text color="red" class="mt-2">The saved key can't be read. Enter it again.</flux:text>
              @elseif ($result !== null)
                <flux:text :color="$result['ok'] ? 'emerald' : 'red'" class="mt-2">{{ $result['message'] }}</flux:text>
              @elseif ($status === \App\Enums\AiConnectionStatus::Failed && $problem !== null)
                <flux:text color="red" class="mt-2">{{ $problem->message($provider) }}</flux:text>
              @elseif ($status === \App\Enums\AiConnectionStatus::Untested)
                <flux:text variant="subtle" class="mt-2">Not tested yet.</flux:text>
              @endif
            </div>
          @endif
        </x-slot:descriptionSlot>

        <x-slot:action>
          @if (! $isSetUp)
            <flux:modal.trigger name="ai-connect-{{ $value }}">
              <flux:button size="sm" variant="primary" x-bind:disabled="connecting === '{{ $value }}'">Connect</flux:button>
            </flux:modal.trigger>
          @else
            <div class="flex items-center gap-2">
              @if ($state['undecryptable'])
                <flux:modal.trigger name="ai-edit-{{ $value }}">
                  <flux:button size="sm" variant="filled">Edit</flux:button>
                </flux:modal.trigger>
              @elseif (! $state['active'] || ! $hasUsableActive)
                <flux:modal.trigger name="ai-use-{{ $value }}">
                  <flux:button
                    size="sm"
                    variant="filled"
                    wire:loading.attr="disabled"
                    wire:target="useProvider('{{ $value }}')"
                  >Use</flux:button>
                </flux:modal.trigger>
              @elseif ($status === \App\Enums\AiConnectionStatus::Failed)
                <div class="hidden md:block">
                  <flux:button size="sm" variant="filled" wire:click="testConnection('{{ $value }}')">
                    Test again
                  </flux:button>
                </div>
              @elseif ($status === \App\Enums\AiConnectionStatus::Untested)
                <div class="hidden md:block">
                  <flux:button size="sm" variant="filled" wire:click="testConnection('{{ $value }}')">
                    Test connection
                  </flux:button>
                </div>
              @endif

              <flux:dropdown align="end">
                <flux:button
                  size="sm"
                  variant="ghost"
                  :square="true"
                  title="Actions for {{ $label }}"
                  aria-label="Actions for {{ $label }}"
                >
                  <x-phosphor-dots-three-bold class="size-4" />
                </flux:button>

                <flux:menu>
                  <flux:menu.item x-on:click="$dispatch('modal-show', { name: 'ai-edit-{{ $value }}' })">
                    Edit
                  </flux:menu.item>

                  @if ($state['configured'])
                    <flux:menu.item wire:click="testConnection('{{ $value }}')">
                      Test connection
                    </flux:menu.item>
                  @endif

                  @if ($state['origin'] === 'settings' || $state['undecryptable'])
                    <flux:menu.separator />
                    <flux:menu.item
                      variant="danger"
                      x-on:click="$dispatch('modal-show', { name: 'ai-disconnect-{{ $value }}' })"
                    >
                      {{ $state['hasEnvFallback'] ? 'Remove saved key' : 'Disconnect' }}
                    </flux:menu.item>
                  @endif
                </flux:menu>
              </flux:dropdown>
            </div>
          @endif
        </x-slot:action>
      </x-ui.settings.row>
    @endforeach
  </x-ui.settings.card>

  @if ($anyConfigured)
    <flux:text class="px-6">
      {{ $hasUsableActive ? 'Used to describe sources by topic and kind.' : 'No provider is in use, so new sources are not described.' }}
      <flux:link href="https://neuplace.app/docs/auto-tagging/" target="_blank" rel="noopener noreferrer">Learn more</flux:link>
    </flux:text>
  @endif
  </div>

  @foreach ($providers as $item)
    @php
      $provider = $item['enum'];
      $value = $item['value'];
      $label = $item['label'];
      $state = $item['state'];
      $isSetUp = $item['isSetUp'];
      $storedUrl = $item['storedUrl'];
      $storedModel = $item['storedModel'];
    @endphp

    @if (! $isSetUp)
      <flux:modal name="ai-connect-{{ $value }}" class="w-[calc(100vw-2rem)] max-w-md" wire:key="ai-connect-modal-{{ $value }}">
        <form
          class="space-y-6"
          x-data="aiConnectionForm({
            provider: '{{ $value }}',
            action: 'connect',
            background: {{ Js::from($provider->requiresUrl()) }},
            required: {{ Js::from(array_keys(array_filter(['apiKey' => $provider->requiresKey(), 'url' => $provider->requiresUrl(), 'model' => $provider->requiresModel()]))) }},
            dialog: 'ai-connect-{{ $value }}',
            url: '',
            model: '',
          })"
          x-on:close.window.capture="if ($event.target?.dataset?.modal === dialog) closed()"
          x-on:submit.prevent="submit()"
        >
          <div>
            <flux:heading size="lg">Connect {{ $label }}</flux:heading>
          </div>

          <div class="space-y-4">
            @if ($provider->requiresKey())
              <flux:field>
                <flux:label>API key</flux:label>
                <flux:input
                  size="sm"
                  type="password"
                  autocomplete="off"
                  x-model="apiKey"
                  x-bind:disabled="busy"
                  placeholder="Paste your API key"
                />
                @if ($provider === \App\Enums\AiProvider::Gemini)
                  <flux:description>
                    <flux:link href="https://aistudio.google.com/apikey" target="_blank" rel="noopener noreferrer">Get an API key</flux:link>
                  </flux:description>
                @endif
                @if ($errorsFor === $value)
                  <flux:error name="apiKey" />
                @endif
              </flux:field>
            @endif

            @if ($provider->requiresUrl())
              <flux:field>
                <flux:label>Address</flux:label>
                <flux:input
                  size="sm"
                  type="url"
                  autocomplete="off"
                  x-model="url"
                  x-on:input="onUrlInput()"
                  x-on:change="onUrlChange()"
                  x-bind:disabled="busy"
                  placeholder="http://host.docker.internal:11434"
                />
                @if ($errorsFor === $value)
                  <flux:error name="url" />
                @endif
              </flux:field>
            @endif

            <flux:field>
              <flux:label>Model</flux:label>
              @if ($provider === \App\Enums\AiProvider::Ollama)
                <template x-if="models.length > 0">
                  <flux:select
                    size="sm"
                    x-model="model"
                    x-ref="modelSelect"
                    x-bind:disabled="busy"
                  >
                    <template x-if="models.length > 1">
                      <option value="" disabled>Choose a model</option>
                    </template>
                    <template x-for="name in models" :key="name">
                      <option x-bind:value="name" x-bind:selected="model === name" x-text="name"></option>
                    </template>
                  </flux:select>
                </template>
                <template x-if="models.length === 0">
                  <flux:input
                    size="sm"
                    type="text"
                    autocomplete="off"
                    x-model="model"
                    x-bind:disabled="busy"
                    placeholder="-"
                  />
                </template>
                <template x-if="loadingModels">
                  <flux:text size="sm" variant="subtle">Looking for models...</flux:text>
                </template>
                <template x-if="! loadingModels && modelsMessage">
                  <flux:text size="sm" variant="subtle" x-text="modelsMessage"></flux:text>
                </template>
              @else
                <flux:input
                  size="sm"
                  type="text"
                  autocomplete="off"
                  x-model="model"
                  x-bind:disabled="busy"
                  :placeholder="$provider->defaultModel()"
                />
              @endif
              <flux:description>
                {{ $provider === \App\Enums\AiProvider::Gemini ? 'Leave empty for the default.' : 'The first connection can take up to a minute while the model loads.' }}
              </flux:description>
              @if ($errorsFor === $value)
                <flux:error name="model" />
              @endif
            </flux:field>
          </div>

          <div class="space-y-4">
            @if ($errorsFor === $value)
              <flux:error name="connection" />
            @endif

            <div class="flex justify-end gap-2">
              <flux:modal.close>
                <flux:button size="sm" variant="ghost" type="button" x-bind:disabled="busy" x-on:click="reset()">
                  Cancel
                </flux:button>
              </flux:modal.close>

              <flux:button size="sm" variant="primary" type="submit" :loading="false" x-bind:disabled="busy || incomplete">
                <span x-text="busy ? 'Connecting...' : 'Connect'">Connect</span>
              </flux:button>
            </div>
          </div>
        </form>
      </flux:modal>
    @else
      <flux:modal
        name="ai-edit-{{ $value }}"
        class="w-[calc(100vw-2rem)] max-w-md"
        wire:key="ai-edit-modal-{{ $value }}-{{ md5($storedUrl.'|'.$storedModel.'|'.($state['lastFour'] ?? '').'|'.($state['undecryptable'] ? '1' : '0')) }}"
      >
        <form
          class="space-y-6"
          x-data="aiConnectionForm({
            provider: '{{ $value }}',
            action: 'updateConnection',
            required: {{ Js::from(array_keys(array_filter(['url' => $provider->requiresUrl(), 'model' => $provider->requiresModel()]))) }},
            dialog: 'ai-edit-{{ $value }}',
            url: {{ Js::from($storedUrl) }},
            model: {{ Js::from($storedModel) }},
          })"
          @if ($provider === \App\Enums\AiProvider::Ollama)
            x-on:modal-show.window="if ($event.detail?.name === dialog) open()"
          @endif
          x-on:close.window.capture="if ($event.target?.dataset?.modal === dialog) closed()"
          x-on:submit.prevent="submit()"
        >
          <div>
            <flux:heading size="lg">Edit {{ $label }}</flux:heading>
          </div>

          <div class="space-y-4">
            @if ($provider->requiresKey())
              @php
                $keyPlaceholder = $state['undecryptable']
                    ? 'Enter a new API key'
                    : ($state['origin'] === 'env'
                        ? 'Leave empty to keep the key from .env'
                        : 'Leave empty to keep ****'.$state['lastFour']);
              @endphp
              <flux:field>
                <flux:label>API key</flux:label>
                <flux:input
                  size="sm"
                  type="password"
                  autocomplete="off"
                  x-model="apiKey"
                  x-bind:disabled="busy"
                  :placeholder="$keyPlaceholder"
                />
                @if ($errorsFor === $value)
                  <flux:error name="apiKey" />
                @endif
              </flux:field>
            @endif

            @if ($provider->requiresUrl())
              <flux:field>
                <flux:label>Address</flux:label>
                <flux:input
                  size="sm"
                  type="url"
                  autocomplete="off"
                  x-model="url"
                  x-on:input="onUrlInput()"
                  x-on:change="onUrlChange()"
                  x-bind:disabled="busy"
                  placeholder="http://host.docker.internal:11434"
                />
                @if ($errorsFor === $value)
                  <flux:error name="url" />
                @endif
              </flux:field>
            @endif

            <flux:field>
              <flux:label>Model</flux:label>
              @if ($provider === \App\Enums\AiProvider::Ollama)
                <template x-if="models.length > 0">
                  <flux:select
                    size="sm"
                    x-model="model"
                    x-ref="modelSelect"
                    x-bind:disabled="busy"
                  >
                    <template x-if="models.length > 1 || missingSavedModel">
                      <option value="" disabled>Choose a model</option>
                    </template>
                    <template x-if="missingSavedModel">
                      <option x-bind:value="initialModel" x-bind:selected="model === initialModel" x-text="initialModel + ' (not installed)'"></option>
                    </template>
                    <template x-for="name in models" :key="name">
                      <option x-bind:value="name" x-bind:selected="model === name" x-text="name"></option>
                    </template>
                  </flux:select>
                </template>
                <template x-if="models.length === 0">
                  <flux:input
                    size="sm"
                    type="text"
                    autocomplete="off"
                    x-model="model"
                    x-bind:disabled="busy"
                    placeholder="-"
                  />
                </template>
                <template x-if="loadingModels">
                  <flux:text size="sm" variant="subtle">Looking for models...</flux:text>
                </template>
                <template x-if="! loadingModels && modelsMessage">
                  <flux:text size="sm" variant="subtle" x-text="modelsMessage"></flux:text>
                </template>
              @else
                <flux:input
                  size="sm"
                  type="text"
                  autocomplete="off"
                  x-model="model"
                  x-bind:disabled="busy"
                  :placeholder="$provider->defaultModel()"
                />
              @endif
              <flux:description>
                {{ $provider === \App\Enums\AiProvider::Gemini ? 'Leave empty for the default.' : 'The first connection can take up to a minute while the model loads.' }}
              </flux:description>
              @if ($errorsFor === $value)
                <flux:error name="model" />
              @endif
            </flux:field>
          </div>

          <div class="space-y-4">
            @if ($errorsFor === $value)
              <flux:error name="connection" />
            @endif

            <div class="flex justify-end gap-2">
              <flux:modal.close>
                <flux:button size="sm" variant="ghost" type="button" x-bind:disabled="busy" x-on:click="reset()">
                  Cancel
                </flux:button>
              </flux:modal.close>

              <flux:button size="sm" variant="primary" type="submit" :loading="false" x-bind:disabled="busy || incomplete">
                <span x-text="busy ? 'Saving...' : 'Save'">Save</span>
              </flux:button>
            </div>
          </div>
        </form>
      </flux:modal>

      @if (! $state['active'] || ! $hasUsableActive)
        <flux:modal name="ai-use-{{ $value }}" class="w-[calc(100vw-2rem)] max-w-md" wire:key="ai-use-modal-{{ $value }}">
          <div class="space-y-6">
            <div>
              <flux:heading size="lg">Use {{ $label }}?</flux:heading>
              <flux:subheading>
                @if ($hasUsableActive && $activeProvider !== $provider)
                  Source information will go to {{ $label }} instead of {{ $activeProvider->label() }}. If you use "Describe my sources", choosing this counts as your consent. Anyone else using it has to accept in Settings &gt; Content first; until then, their new sources are not described.
                @else
                  Source information will go to {{ $label }}. If you use "Describe my sources", choosing this counts as your consent. Anyone else using it has to accept in Settings &gt; Content first; until then, their new sources are not described.
                @endif
              </flux:subheading>
            </div>

            <div class="flex justify-end gap-2">
              <flux:modal.close>
                <flux:button size="sm" variant="ghost" type="button">
                  Cancel
                </flux:button>
              </flux:modal.close>

              <flux:modal.close>
                <flux:button size="sm" variant="primary" type="button" wire:click="useProvider('{{ $value }}')">
                  Use {{ $label }}
                </flux:button>
              </flux:modal.close>
            </div>
          </div>
        </flux:modal>
      @endif

      @if ($state['origin'] === 'settings' || $state['undecryptable'])
        <flux:modal name="ai-disconnect-{{ $value }}" class="w-[calc(100vw-2rem)] max-w-md" wire:key="ai-disconnect-modal-{{ $value }}">
          <div class="space-y-6">
            <div>
              <flux:heading size="lg">
                {{ $state['hasEnvFallback'] ? 'Remove the saved key?' : 'Disconnect '.$label.'?' }}
              </flux:heading>
              <flux:subheading>
                @if ($state['hasEnvFallback'])
                  The key from .env will be used instead, with the default model.
                @elseif ($state['active'])
                  It is in use. New sources are not described until you use another provider. The saved {{ $provider->requiresKey() ? 'API key' : 'address' }} and model are deleted from Neuplace. You can connect again at any time.
                @else
                  The saved {{ $provider->requiresKey() ? 'API key' : 'address' }} and model are deleted from Neuplace. You can connect again at any time.
                @endif
              </flux:subheading>
            </div>

            <div class="flex justify-end gap-2">
              <flux:modal.close>
                <flux:button size="sm" variant="ghost" type="button">
                  Cancel
                </flux:button>
              </flux:modal.close>

              <flux:button
                size="sm"
                variant="danger"
                type="button"
                wire:click="disconnect('{{ $value }}')"
              >
                {{ $state['hasEnvFallback'] ? 'Remove saved key' : 'Disconnect' }}
              </flux:button>
            </div>
          </div>
        </flux:modal>
      @endif
    @endif
  @endforeach
</section>
