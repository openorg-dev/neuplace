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
use App\Services\Ai\OllamaModels;
use App\Traits\WithAuthorizationChecks;
use Closure;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Renderless;
use Livewire\Component;

class AiSettings extends Component
{
    use WithAuthorizationChecks;

    /**
     * Manual test results keyed by provider value.
     *
     * @var array<string, array{ok: bool, message: string}>
     */
    public array $results = [];

    /** Provider the current form errors belong to; every provider's window shares one error bag. */
    #[Locked]
    public ?string $errorsFor = null;

    public function mount(): void
    {
        $this->authorizeCeAdmin();
    }

    public function connect(
        string $provider,
        ?string $apiKey = null,
        ?string $url = null,
        ?string $model = null,
    ): void {
        $this->authorizeCeAdmin();
        $this->resetValidation();
        $this->errorsFor = $provider;

        $selected = $this->validateProvider($provider);
        $aiSettings = app(AiSettingsService::class);
        $state = $aiSettings->state($selected);

        if ($state['configured'] || $state['undecryptable']) {
            $this->addError('connection', 'This provider is already connected.');

            return;
        }

        $trimmedKey = trim((string) $apiKey);
        $trimmedUrl = trim((string) $url);
        $trimmedModel = trim((string) $model);

        try {
            $this->validateFields($selected, $state, $trimmedKey, $trimmedUrl, $trimmedModel);
        } catch (ValidationException $e) {
            $this->showConnectFailureInRow($selected, $e->validator->errors()->first());

            throw $e;
        }

        try {
            $this->checkRateLimit('ai_connection_test', 5, 60);
        } catch (RateLimitException) {
            $this->addError('connection', 'Too many tests. Try again in a minute. Nothing was saved.');
            $this->showConnectFailureInRow($selected, 'Too many tests. Try again in a minute.');

            return;
        }

        $config = new AiProviderConfig(
            provider: $selected,
            apiKey: $selected->requiresKey() ? ($trimmedKey !== '' ? $trimmedKey : null) : null,
            url: $selected->requiresUrl() ? ($trimmedUrl !== '' ? $trimmedUrl : null) : null,
            model: $trimmedModel !== '' ? $trimmedModel : $selected->defaultModel(),
            origin: 'settings',
            undecryptable: false,
        );

        $result = app(AiConnectionTester::class)->test($config);

        if (! $result['ok']) {
            $this->addTestFailureError($selected, $result['problem'], $result['message'].$this->dockerHint($result['problem'], $url), 'Nothing was saved.');
            $this->showConnectFailureInRow($selected, $result['message'].$this->dockerHint($result['problem'], $url));

            return;
        }

        $activate = ! $aiSettings->isConfigured();

        $aiSettings->save(
            $selected,
            $trimmedKey !== '' ? $trimmedKey : null,
            $trimmedUrl !== '' ? $trimmedUrl : null,
            $trimmedModel !== '' ? $trimmedModel : null,
            activate: $activate,
        );

        $savedConfig = $aiSettings->resolve($selected);
        app(AiConnectionHealth::class)->record($savedConfig, null, becameActive: $activate);

        unset($this->results[$selected->value]);
        $this->announceChange();
        $this->dispatch('modal-close', name: 'ai-connect-'.$selected->value);
    }

    public function updateConnection(
        string $provider,
        ?string $apiKey = null,
        ?string $url = null,
        ?string $model = null,
    ): void {
        $this->authorizeCeAdmin();
        $this->resetValidation();
        $this->errorsFor = $provider;

        $selected = $this->validateProvider($provider);
        $aiSettings = app(AiSettingsService::class);
        $state = $aiSettings->state($selected);

        if (! $state['configured'] && ! $state['undecryptable']) {
            $this->addError('connection', 'Connect this provider first.');

            return;
        }

        $trimmedKey = trim((string) $apiKey);
        $trimmedUrl = trim((string) $url);
        $trimmedModel = trim((string) $model);

        $this->validateFields($selected, $state, $trimmedKey, $trimmedUrl, $trimmedModel);

        try {
            $this->checkRateLimit('ai_connection_test', 5, 60);
        } catch (RateLimitException) {
            $this->addError('connection', 'Too many tests. Try again in a minute. Your saved connection is unchanged.');

            return;
        }

        $stored = $aiSettings->resolve($selected);

        $config = new AiProviderConfig(
            provider: $selected,
            apiKey: $selected->requiresKey() ? ($trimmedKey !== '' ? $trimmedKey : $stored->apiKey) : null,
            url: $selected->requiresUrl() ? ($trimmedUrl !== '' ? $trimmedUrl : null) : null,
            model: $trimmedModel !== '' ? $trimmedModel : $selected->defaultModel(),
            origin: $trimmedKey !== '' ? 'settings' : $stored->origin,
            undecryptable: false,
        );

        $result = app(AiConnectionTester::class)->test($config);

        if (! $result['ok']) {
            $this->addTestFailureError($selected, $result['problem'], $result['message'].$this->dockerHint($result['problem'], $url), 'Your saved connection is unchanged.');

            return;
        }

        $aiSettings->save(
            $selected,
            $trimmedKey !== '' ? $trimmedKey : null,
            $trimmedUrl !== '' ? $trimmedUrl : null,
            $trimmedModel !== '' ? $trimmedModel : null,
            activate: false,
        );

        $savedConfig = $aiSettings->resolve($selected);
        app(AiConnectionHealth::class)->record($savedConfig, null, becameActive: false);

        unset($this->results[$selected->value]);
        $this->announceChange();
        $this->dispatch('modal-close', name: 'ai-edit-'.$selected->value);
    }

    /**
     * The window closes as soon as the owner confirms, because a local model can
     * take a while to answer. The outcome is therefore shown in the row.
     */
    public function useProvider(string $provider): void
    {
        $this->authorizeCeAdmin();
        $this->resetValidation();

        $selected = $this->validateProvider($provider);
        $aiSettings = app(AiSettingsService::class);
        $state = $aiSettings->state($selected);

        if (! $state['configured']) {
            $this->results[$selected->value] = [
                'ok' => false,
                'message' => $state['undecryptable']
                    ? "The saved key can't be read. Enter it again."
                    : 'Connect this provider first.',
            ];

            return;
        }

        $previous = $aiSettings->activeProvider();
        $hadUsableActive = $aiSettings->isConfigured();
        $suffix = ($hadUsableActive && $previous !== $selected)
            ? " {$previous->label()} stays in use."
            : ' Nothing has changed.';

        try {
            $this->checkRateLimit('ai_connection_test', 5, 60);
        } catch (RateLimitException) {
            $this->results[$selected->value] = [
                'ok' => false,
                'message' => 'Too many tests. Try again in a minute.'.$suffix,
            ];

            return;
        }

        $config = $aiSettings->resolve($selected);
        $result = app(AiConnectionTester::class)->test($config);
        $health = app(AiConnectionHealth::class);

        if (! $result['ok']) {
            $health->record($config, $result['problem']);
            $this->announceChange();
            $this->results[$selected->value] = [
                'ok' => false,
                'message' => $result['message'].$suffix,
            ];

            return;
        }

        $becameActive = ! $hadUsableActive || $previous !== $selected;
        $aiSettings->activate($selected);
        $this->acceptForOwner($selected);
        $health->record($config, null, becameActive: $becameActive);

        unset($this->results[$selected->value]);
        $this->announceChange();
    }

    /**
     * The owner confirmed the switch in the "Use" modal, which says where source
     * information will go, so their own auto-tagging consent moves with it. Runs
     * before the health record, whose backfill then includes the owner's waiting
     * sources. Other users still accept in Settings > Content.
     */
    private function acceptForOwner(AiProvider $provider): void
    {
        $user = auth()->user();

        if (! $user->usesAutoTagging() || $user->acceptsAiProvider($provider)) {
            return;
        }

        $preferences = $user->preferences ?? [];
        $preferences['auto_tagging_consented_at'] = now()->toIso8601String();
        $preferences['auto_tagging_provider'] = $provider->value;
        $user->update(['preferences' => $preferences]);
    }

    public function testConnection(string $provider): void
    {
        $this->authorizeCeAdmin();
        $this->resetValidation();
        $this->errorsFor = $provider;

        $selected = $this->validateProvider($provider);
        $aiSettings = app(AiSettingsService::class);
        $state = $aiSettings->state($selected);

        if (! $state['configured']) {
            $this->addError(
                'connection',
                $state['undecryptable']
                    ? "The saved key can't be read. Enter it again."
                    : 'Connect this provider first.',
            );

            return;
        }

        try {
            $this->checkRateLimit('ai_connection_test', 5, 60);
        } catch (RateLimitException) {
            $this->results[$selected->value] = [
                'ok' => false,
                'message' => 'Too many tests. Try again in a minute.',
            ];

            return;
        }

        $config = $aiSettings->resolve($selected);
        $result = app(AiConnectionTester::class)->test($config);
        app(AiConnectionHealth::class)->record($config, $result['problem']);

        $this->results[$selected->value] = [
            'ok' => $result['ok'],
            'message' => $result['message'],
        ];

        $this->announceChange();
    }

    public function disconnect(string $provider): void
    {
        $this->authorizeCeAdmin();
        $this->resetValidation();

        $selected = $this->validateProvider($provider);
        $aiSettings = app(AiSettingsService::class);
        $state = $aiSettings->state($selected);

        if ($state['origin'] !== 'settings' && ! $state['undecryptable']) {
            return;
        }

        $aiSettings->remove($selected);
        unset($this->results[$selected->value]);

        $this->announceChange();
        $this->dispatch('modal-close', name: 'ai-disconnect-'.$selected->value);
    }

    public function resetModalErrors(?string $provider = null): void
    {
        $this->authorizeCeAdmin();
        $this->resetValidation();

        $selected = AiProvider::tryFrom((string) $provider);
        if ($selected !== null && ! app(AiSettingsService::class)->state($selected)['configured']) {
            unset($this->results[$selected->value]);
        }
    }

    /**
     * The window of a provider on the owner's own server closes while it connects,
     * so the reason also has to be in the row.
     */
    private function showConnectFailureInRow(AiProvider $provider, string $message): void
    {
        if ($provider->requiresUrl()) {
            $this->results[$provider->value] = ['ok' => false, 'message' => $message];
        }
    }

    /**
     * @return array{models: list<string>, message: ?string}
     */
    #[Renderless]
    public function listModels(string $url): array
    {
        $this->authorizeCeAdmin();

        $trimmedUrl = trim($url);

        $validator = Validator::make(
            ['url' => $trimmedUrl],
            ['url' => $this->urlRules()],
            $this->validationMessages(),
        );

        if ($validator->fails()) {
            return [
                'models' => [],
                'message' => $validator->errors()->first('url'),
            ];
        }

        try {
            $this->checkRateLimit('ai_ollama_models', 20, 60);
        } catch (RateLimitException) {
            return [
                'models' => [],
                'message' => 'Too many tries. Try again in a minute.',
            ];
        }

        $result = app(OllamaModels::class)->list($trimmedUrl);

        if ($result['problem'] !== null) {
            return [
                'models' => [],
                'message' => $result['problem']->message(AiProvider::Ollama).$this->dockerHint($result['problem'], $trimmedUrl),
            ];
        }

        if ($result['models'] === []) {
            return [
                'models' => [],
                'message' => 'No models are installed. Run "ollama pull llama3.2:3b" on the server, then try again.',
            ];
        }

        return [
            'models' => $result['models'],
            'message' => null,
        ];
    }

    private function addTestFailureError(
        AiProvider $provider,
        ?AiConnectionProblem $problem,
        string $message,
        string $unchangedSuffix,
    ): void {
        $field = match ($problem) {
            AiConnectionProblem::KeyRejected => 'apiKey',
            AiConnectionProblem::ModelNotFound => 'model',
            AiConnectionProblem::WrongAddress, AiConnectionProblem::Unreachable => $provider->requiresUrl() ? 'url' : 'connection',
            default => 'connection',
        };

        $this->addError($field, $field === 'connection' ? $message.' '.$unchangedSuffix : $message);
    }

    /**
     * Inside a container, localhost is the container itself and not the computer Ollama runs on.
     */
    private function dockerHint(?AiConnectionProblem $problem, ?string $url): string
    {
        $host = parse_url(trim((string) $url), PHP_URL_HOST);

        return $problem === AiConnectionProblem::Unreachable && in_array($host, ['localhost', '127.0.0.1', '[::1]'], true)
            ? ' If Neuplace runs in Docker, use http://host.docker.internal:11434.'
            : '';
    }

    private function announceChange(): void
    {
        $this->dispatch('ai-settings-updated');
        $this->dispatch('ai-attention-changed', needed: app(AiConnectionHealth::class)->needsAttention());
    }

    private function validateProvider(string $provider): AiProvider
    {
        Validator::make(
            ['provider' => $provider],
            ['provider' => ['required', Rule::in(array_column(AiProvider::cases(), 'value'))]],
            ['provider.*' => 'Select a valid AI provider.'],
        )->validate();

        return AiProvider::from($provider);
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
            'url' => $provider->requiresUrl() ? $this->urlRules() : ['nullable'],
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

    /**
     * @return array<int, mixed>
     */
    private function urlRules(): array
    {
        return [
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
        ];
    }

    private function authorizeCeAdmin(): void
    {
        if (! Gate::allows('ce-admin')) {
            abort(403);
        }
    }

    public function render()
    {
        $aiSettings = app(AiSettingsService::class);
        $health = app(AiConnectionHealth::class);

        $providers = [];
        $anyConfigured = false;

        foreach (AiProvider::cases() as $provider) {
            $state = $aiSettings->state($provider);
            $isSetUp = $state['configured'] || $state['undecryptable'];
            if ($isSetUp) {
                $anyConfigured = true;
            }

            $status = $health->status($provider);
            $problem = $status === AiConnectionStatus::Failed
                ? ($health->problem($provider) ?? AiConnectionProblem::Unknown)
                : null;

            $providers[] = [
                'enum' => $provider,
                'value' => $provider->value,
                'label' => $provider->label(),
                'state' => $state,
                'isSetUp' => $isSetUp,
                'status' => $status,
                'problem' => $problem,
                'storedUrl' => $aiSettings->storedUrl($provider) ?? '',
                'storedModel' => $aiSettings->storedModel($provider) ?? '',
                'result' => $this->results[$provider->value] ?? null,
            ];
        }

        return view('livewire.settings.ai-settings', [
            'providers' => $providers,
            'anyConfigured' => $anyConfigured,
            'hasUsableActive' => $aiSettings->isConfigured(),
            'activeProvider' => $aiSettings->activeProvider(),
        ]);
    }
}
