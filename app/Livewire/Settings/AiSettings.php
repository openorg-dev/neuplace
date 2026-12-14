<?php

declare(strict_types=1);

namespace App\Livewire\Settings;

use App\Enums\AiConnectionProblem;
use App\Enums\AiConnectionStatus;
use App\Enums\AiProvider;
use App\Exceptions\RateLimitException;
use App\Services\Ai\AiConnectionHealth;
use App\Services\Ai\AiConnectionTester;
use App\Services\Ai\AiProviderConfig;
use App\Services\Ai\AiSettings as AiSettingsService;
use App\Traits\WithAuthorizationChecks;
use Closure;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Component;

class AiSettings extends Component
{
    use WithAuthorizationChecks;

    public string $provider = 'gemini';

    public string $apiKey = '';

    public string $url = '';

    public string $model = '';

    public ?string $errorMessage = null;

    public ?string $flashMessage = null;

    public function mount(AiSettingsService $aiSettings): void
    {
        $this->authorizeCeAdmin();

        $active = $aiSettings->activeProvider();
        $this->provider = $active->value;
        $this->url = $aiSettings->storedUrl($active) ?? '';
        $this->model = $aiSettings->storedModel($active) ?? '';
    }

    public function updatedProvider(string $value): void
    {
        $this->authorizeCeAdmin();
        $this->apiKey = '';
        $this->errorMessage = null;
        $this->flashMessage = null;
        $this->resetValidation();

        $selected = AiProvider::tryFrom($value);

        if ($selected === null) {
            $this->url = '';
            $this->model = '';
            $this->addError('provider', 'Select a valid AI provider.');

            return;
        }

        $aiSettings = app(AiSettingsService::class);
        $this->url = $aiSettings->storedUrl($selected) ?? '';
        $this->model = $aiSettings->storedModel($selected) ?? '';
    }

    public function save(
        AiSettingsService $aiSettings,
        AiConnectionTester $tester,
        AiConnectionHealth $health,
    ): void {
        $this->authorizeCeAdmin();
        $this->errorMessage = null;
        $this->flashMessage = null;
        $this->resetValidation();

        $trimmedKey = trim($this->apiKey);
        $trimmedUrl = trim($this->url);
        $trimmedModel = trim($this->model);
        $this->apiKey = '';

        $selected = $this->validateProvider();
        $state = $aiSettings->state($selected);

        try {
            $this->validateFields($selected, $state, $trimmedKey, $trimmedUrl, $trimmedModel);
        } catch (ValidationException $e) {
            $this->apiKey = '';
            throw $e;
        }

        $previous = $aiSettings->activeProvider();
        $isSwitch = $previous !== $selected;

        // A connection that may be working is only replaced by one that passed its test.
        $switchAfterTest = $isSwitch && in_array(
            $health->status(),
            [AiConnectionStatus::Healthy, AiConnectionStatus::Untested],
            true,
        );

        $aiSettings->save(
            $selected,
            $trimmedKey !== '' ? $trimmedKey : null,
            $trimmedUrl !== '' ? $trimmedUrl : null,
            $trimmedModel !== '' ? $trimmedModel : null,
            activate: ! $switchAfterTest,
        );

        unset($this->aiState, $this->activeProvider, $this->defaultModel, $this->selectedProvider);
        $this->apiKey = '';
        $this->url = $aiSettings->storedUrl($selected) ?? '';
        $this->model = $aiSettings->storedModel($selected) ?? '';

        try {
            $this->checkRateLimit('ai_connection_test', 5, 60);
        } catch (RateLimitException) {
            $this->flashMessage = $switchAfterTest
                ? "AI settings saved. {$previous->label()} stays in use for now; save again in a minute to switch."
                : 'AI settings saved. Test the connection to finish.';
            $this->announceChange();

            return;
        }

        $config = $aiSettings->resolve($selected);
        $result = $tester->test($config);

        if ($switchAfterTest && $result['ok']) {
            $aiSettings->activate($selected);
            unset($this->aiState, $this->activeProvider);
        }

        $health->record($config, $result['problem'], $isSwitch);

        if ($result['ok']) {
            $this->flashMessage = 'AI settings saved. Connection succeeded.';
        } else {
            $this->errorMessage = 'AI settings saved, but: '.$result['message']
                .($switchAfterTest ? " {$previous->label()} stays in use." : '');
        }

        $this->announceChange();
    }

    public function remove(AiSettingsService $aiSettings): void
    {
        $this->authorizeCeAdmin();
        $this->errorMessage = null;
        $this->flashMessage = null;
        $this->resetValidation();
        $this->apiKey = '';

        $selected = $this->validateProvider();

        $aiSettings->remove($selected);
        unset($this->aiState, $this->defaultModel, $this->selectedProvider);
        $this->url = '';
        $this->model = '';

        $this->flashMessage = $this->aiState['active'] && $this->aiState['hasEnvFallback']
            ? 'Saved settings removed. The .env key is now active.'
            : 'Saved settings removed.';

        $this->announceChange();
    }

    public function testConnection(
        AiSettingsService $aiSettings,
        AiConnectionTester $tester,
        AiConnectionHealth $health,
    ): void {
        $this->authorizeCeAdmin();
        $this->errorMessage = null;
        $this->flashMessage = null;
        $this->resetValidation();

        try {
            $this->checkRateLimit('ai_connection_test', 5, 60);
        } catch (RateLimitException $e) {
            $this->errorMessage = $e->getMessage();

            return;
        }

        $selected = $this->validateProvider();
        $typedKey = trim($this->apiKey);
        $typedUrl = trim($this->url);
        $typedModel = trim($this->model);

        $state = $aiSettings->state($selected);
        $this->validateFields($selected, $state, $typedKey, $typedUrl, $typedModel);

        $stored = $aiSettings->resolve($selected);
        $keyToTest = $selected->requiresKey()
            ? ($typedKey !== '' ? $typedKey : $stored->apiKey)
            : null;
        $urlToTest = $selected->requiresUrl()
            ? ($typedUrl !== '' ? $typedUrl : $stored->url)
            : null;
        $modelToTest = $typedModel !== '' ? $typedModel : $selected->defaultModel();

        $config = new AiProviderConfig(
            provider: $selected,
            apiKey: $keyToTest,
            url: $urlToTest,
            model: $modelToTest,
            origin: $stored->origin,
            undecryptable: false,
        );

        $result = $tester->test($config);
        $health->record($config, $result['problem']);

        if ($result['ok']) {
            $this->flashMessage = $result['message'];
        } else {
            $this->errorMessage = $result['message'];
        }

        $this->announceChange();
    }

    /**
     * @return array{
     *     provider: string,
     *     active: bool,
     *     configured: bool,
     *     origin: 'settings'|'env'|null,
     *     model: ?string,
     *     url: ?string,
     *     undecryptable: bool,
     *     lastFour: ?string,
     *     hasEnvFallback: bool,
     * }
     */
    #[Computed]
    public function aiState(): array
    {
        $selected = AiProvider::tryFrom($this->provider) ?? AiProvider::Gemini;

        return app(AiSettingsService::class)->state($selected);
    }

    #[Computed]
    public function activeProvider(): AiProvider
    {
        return app(AiSettingsService::class)->activeProvider();
    }

    #[Computed]
    public function defaultModel(): ?string
    {
        return $this->selectedProvider->defaultModel();
    }

    #[Computed]
    public function selectedProvider(): AiProvider
    {
        return AiProvider::tryFrom($this->provider) ?? AiProvider::Gemini;
    }

    private function announceChange(): void
    {
        $this->dispatch('ai-settings-updated');
        $this->dispatch('ai-attention-changed', needed: app(AiConnectionHealth::class)->needsAttention());
    }

    private function validateProvider(): AiProvider
    {
        Validator::make(
            ['provider' => $this->provider],
            ['provider' => ['required', Rule::in(array_column(AiProvider::cases(), 'value'))]],
            ['provider.*' => 'Select a valid AI provider.'],
        )->validate();

        return AiProvider::from($this->provider);
    }

    /**
     * @param  array{configured: bool}  $state
     */
    private function validateFields(
        AiProvider $provider,
        array $state,
        string $apiKey,
        string $url,
        string $model,
    ): void {
        Validator::make(
            [
                'apiKey' => $apiKey,
                'url' => $url,
                'model' => $model,
            ],
            $this->validationRules($provider, $state),
            $this->validationMessages(),
        )->validate();
    }

    /**
     * @param  array{configured: bool}  $state
     * @return array<string, array<int, mixed>>
     */
    private function validationRules(AiProvider $provider, array $state): array
    {
        $keyRequired = $provider->requiresKey() && ! $state['configured'];

        return [
            'apiKey' => $provider->requiresKey()
                ? [
                    $keyRequired ? 'required' : 'nullable',
                    'string',
                    'min:8',
                    'max:255',
                    'regex:/^[\x21-\x7E]+$/',
                ]
                : ['nullable'],
            'url' => $provider->requiresUrl()
                ? [
                    'required',
                    'string',
                    'max:255',
                    'url:http,https',
                    function (string $attribute, mixed $value, Closure $fail): void {
                        $parts = parse_url((string) $value);
                        if (! is_array($parts) || empty($parts['host']) || isset($parts['user']) || isset($parts['pass'])) {
                            $fail('Enter an http or https address without credentials.');
                        }
                    },
                ]
                : ['nullable'],
            'model' => $provider->requiresModel()
                ? ['required', 'string', 'max:200', 'regex:/^[A-Za-z0-9._:\/-]+$/']
                : ['nullable', 'string', 'max:100', 'regex:/^[A-Za-z0-9._-]+$/'],
        ];
    }

    /**
     * @return array<string, string>
     */
    private function validationMessages(): array
    {
        return [
            'apiKey.required' => 'Enter an API key.',
            'apiKey.min' => 'The API key is too short.',
            'apiKey.regex' => 'The API key contains invalid characters.',
            'url.required' => 'Enter the Ollama server address.',
            'url.url' => 'Enter a valid http or https address.',
            'url.max' => 'The server address must not exceed 255 characters.',
            'model.required' => 'Enter a model name.',
            'model.max' => 'The model name is too long.',
            'model.regex' => 'The model name contains invalid characters.',
        ];
    }

    private function authorizeCeAdmin(): void
    {
        if (! Gate::allows('ce-admin')) {
            $this->apiKey = '';
            abort(403);
        }
    }

    public function render()
    {
        $health = app(AiConnectionHealth::class);

        // The status describes the connection in use, so it is left out while another provider is viewed.
        $status = $this->aiState['active'] ? $health->status() : null;

        return view('livewire.settings.ai-settings', [
            'connectionStatus' => $status,
            'connectionProblem' => $status === AiConnectionStatus::Failed
                ? ($health->problem() ?? AiConnectionProblem::Unknown)
                : null,
        ]);
    }
}
