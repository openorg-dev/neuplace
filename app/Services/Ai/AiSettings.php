<?php

declare(strict_types=1);

namespace App\Services\Ai;

use App\Models\AiSetting;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Resolves the active Gemini API key and model from Settings with .env fallback.
 *
 * Reads from the database on every call without request or cache memoization so
 * changes take effect immediately for both web requests and running workers.
 */
class AiSettings
{
    public const PROVIDER_GEMINI = 'gemini';

    public function apiKey(): ?string
    {
        return $this->resolve()['apiKey'];
    }

    /**
     * @return 'settings'|'env'|null
     */
    public function origin(): ?string
    {
        return $this->resolve()['origin'];
    }

    public function model(): string
    {
        return $this->resolve()['model'];
    }

    public function isConfigured(): bool
    {
        return $this->apiKey() !== null;
    }

    public function hasUndecryptableKey(): bool
    {
        return $this->resolve()['undecryptable'];
    }

    public function lastFour(): ?string
    {
        $key = $this->apiKey();

        if ($key === null || $key === '') {
            return null;
        }

        return mb_substr($key, -4);
    }

    public function envApiKey(): ?string
    {
        $key = config('prism.providers.gemini.api_key');

        if (! is_string($key)) {
            return null;
        }

        $trimmed = trim($key);

        return $trimmed !== '' ? $trimmed : null;
    }

    public function storedModel(): ?string
    {
        $setting = AiSetting::query()
            ->where('provider', self::PROVIDER_GEMINI)
            ->first();

        if (! $setting || ! is_string($setting->model)) {
            return null;
        }

        $trimmed = trim($setting->model);

        return $trimmed !== '' ? $trimmed : null;
    }

    public function defaultModel(): string
    {
        return (string) config('tagging.model', 'gemini-4-hydrogen');
    }

    public function saveGemini(?string $apiKey, ?string $model): void
    {
        $normalizedModel = is_string($model) && trim($model) !== '' ? trim($model) : null;
        $normalizedKey = is_string($apiKey) && trim($apiKey) !== '' ? trim($apiKey) : null;

        DB::transaction(function () use ($normalizedKey, $normalizedModel): void {
            $existing = AiSetting::query()
                ->where('provider', self::PROVIDER_GEMINI)
                ->first();

            $encryptedKey = $normalizedKey !== null
                ? Crypt::encryptString($normalizedKey)
                : $existing?->getRawOriginal('api_key');

            if ($encryptedKey === null && $normalizedModel === null) {
                AiSetting::query()
                    ->where('provider', self::PROVIDER_GEMINI)
                    ->delete();

                return;
            }

            // Replace via query builder so Eloquent never decrypts the old value when comparing attributes.
            AiSetting::query()
                ->where('provider', self::PROVIDER_GEMINI)
                ->delete();

            $now = now();
            DB::table('ai_settings')->insert([
                'provider' => self::PROVIDER_GEMINI,
                'api_key' => $encryptedKey,
                'model' => $normalizedModel,
                'created_at' => $existing?->created_at ?? $now,
                'updated_at' => $now,
            ]);
        });
    }

    public function removeGemini(): void
    {
        AiSetting::query()
            ->where('provider', self::PROVIDER_GEMINI)
            ->delete();
    }

    /**
     * Display state for the settings screen. Never contains the key itself.
     *
     * @return array{configured: bool, origin: 'settings'|'env'|null, model: string, undecryptable: bool, lastFour: ?string, hasEnvFallback: bool}
     */
    public function state(): array
    {
        $resolved = $this->resolve();
        $apiKey = $resolved['apiKey'];

        return [
            'configured' => $apiKey !== null,
            'origin' => $resolved['origin'],
            'model' => $resolved['model'],
            'undecryptable' => $resolved['undecryptable'],
            'lastFour' => ($apiKey !== null && $apiKey !== '') ? mb_substr($apiKey, -4) : null,
            'hasEnvFallback' => $this->envApiKey() !== null,
        ];
    }

    /**
     * @return array{apiKey: ?string, origin: 'settings'|'env'|null, model: string, undecryptable: bool}
     */
    private function resolve(): array
    {
        $setting = AiSetting::query()
            ->where('provider', self::PROVIDER_GEMINI)
            ->first();

        $model = ($setting && is_string($setting->model) && trim($setting->model) !== '')
            ? trim($setting->model)
            : $this->defaultModel();

        if ($setting !== null && filled($setting->getRawOriginal('api_key'))) {
            try {
                $decrypted = $setting->api_key;
            } catch (DecryptException) {
                Log::warning('Stored AI API key could not be decrypted', [
                    'provider' => self::PROVIDER_GEMINI,
                ]);

                return [
                    'apiKey' => null,
                    'origin' => null,
                    'model' => $model,
                    'undecryptable' => true,
                ];
            }

            if (is_string($decrypted) && trim($decrypted) !== '') {
                return [
                    'apiKey' => trim($decrypted),
                    'origin' => 'settings',
                    'model' => $model,
                    'undecryptable' => false,
                ];
            }
        }

        $envKey = $this->envApiKey();

        if ($envKey !== null) {
            return [
                'apiKey' => $envKey,
                'origin' => 'env',
                'model' => $model,
                'undecryptable' => false,
            ];
        }

        return [
            'apiKey' => null,
            'origin' => null,
            'model' => $model,
            'undecryptable' => false,
        ];
    }
}
