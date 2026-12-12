<?php

declare(strict_types=1);

namespace App\Livewire\Settings;

use App\Exceptions\RateLimitException;
use App\Services\Ai\AiConnectionTester;
use App\Services\Ai\AiSettings as AiSettingsService;
use App\Traits\WithAuthorizationChecks;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Component;

class AiSettings extends Component
{
    use WithAuthorizationChecks;

    public string $apiKey = '';

    public string $model = '';

    public ?string $errorMessage = null;

    public ?string $flashMessage = null;

    public function mount(AiSettingsService $aiSettings): void
    {
        $this->authorizeCeAdmin();

        $this->model = $aiSettings->storedModel() ?? '';
    }

    public function save(AiSettingsService $aiSettings): void
    {
        $this->authorizeCeAdmin();
        $this->errorMessage = null;
        $this->flashMessage = null;

        $trimmedKey = trim($this->apiKey);
        $trimmedModel = trim($this->model);
        $this->apiKey = '';

        $state = $this->aiState;
        $keyRequired = ! $state['configured'];

        try {
            Validator::make(
                [
                    'apiKey' => $trimmedKey,
                    'model' => $trimmedModel,
                ],
                $this->validationRules($keyRequired),
                $this->validationMessages(),
            )->validate();
        } catch (ValidationException $e) {
            $this->apiKey = '';
            throw $e;
        }

        $aiSettings->saveGemini(
            $trimmedKey !== '' ? $trimmedKey : null,
            $trimmedModel !== '' ? $trimmedModel : null,
        );

        unset($this->aiState);
        $this->apiKey = '';
        $this->model = $aiSettings->storedModel() ?? '';
        $this->flashMessage = 'AI settings saved.';
        $this->dispatch('ai-settings-updated');
    }

    public function remove(AiSettingsService $aiSettings): void
    {
        $this->authorizeCeAdmin();
        $this->errorMessage = null;
        $this->flashMessage = null;
        $this->apiKey = '';

        $aiSettings->removeGemini();
        unset($this->aiState);
        $this->model = '';

        $this->flashMessage = $this->aiState['hasEnvFallback']
            ? 'Saved key removed. The .env key is now active.'
            : 'Saved key removed.';

        $this->dispatch('ai-settings-updated');
    }

    public function testConnection(AiSettingsService $aiSettings, AiConnectionTester $tester): void
    {
        $this->authorizeCeAdmin();
        $this->errorMessage = null;
        $this->flashMessage = null;

        try {
            $this->checkRateLimit('ai_connection_test', 5, 60);
        } catch (RateLimitException $e) {
            $this->errorMessage = $e->getMessage();

            return;
        }

        $typedKey = trim($this->apiKey);
        $typedModel = trim($this->model);

        $state = $this->aiState;
        $keyRequired = ! $state['configured'];

        Validator::make(
            [
                'apiKey' => $typedKey,
                'model' => $typedModel,
            ],
            $this->validationRules($keyRequired),
            $this->validationMessages(),
        )->validate();

        $keyToTest = $typedKey !== '' ? $typedKey : ($aiSettings->apiKey() ?? '');
        $modelToTest = $typedModel !== '' ? $typedModel : $aiSettings->defaultModel();

        $result = $tester->test($keyToTest, $modelToTest);

        if ($result['ok']) {
            $this->flashMessage = $result['message'];
        } else {
            $this->errorMessage = $result['message'];
        }
    }

    /**
     * @return array{configured: bool, origin: 'settings'|'env'|null, model: string, undecryptable: bool, lastFour: ?string, hasEnvFallback: bool}
     */
    #[Computed]
    public function aiState(): array
    {
        return app(AiSettingsService::class)->state();
    }

    #[Computed]
    public function defaultModel(): string
    {
        return app(AiSettingsService::class)->defaultModel();
    }

    /**
     * @return array<string, array<int, string>>
     */
    private function validationRules(bool $keyRequired): array
    {
        return [
            'apiKey' => [
                $keyRequired ? 'required' : 'nullable',
                'string',
                'min:8',
                'max:255',
                'regex:/^[\x21-\x7E]+$/',
            ],
            'model' => ['nullable', 'string', 'max:100', 'regex:/^[A-Za-z0-9._-]+$/'],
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
            'model.max' => 'The model name must not exceed 100 characters.',
            'model.regex' => 'The model name may only contain letters, numbers, dots, underscores, and hyphens.',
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
        return view('livewire.settings.ai-settings');
    }
}
