<?php

declare(strict_types=1);

namespace App\Services\Ai;

use App\Enums\AiProvider;
use App\Models\AiSetting;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Resolves and persists per-provider AI configuration from Settings with .env fallback.
 *
 * Reads from the database on every call without request or cache memoization so
 * changes take effect immediately for both web requests and running workers.
 */
class AiSettings
{
    public function activeProvider(): AiProvider
    {
        $active = AiSetting::query()
            ->where('is_active', true)
            ->value('provider');

        if (is_string($active)) {
            return AiProvider::tryFrom($active) ?? AiProvider::Gemini;
        }

        return AiProvider::Gemini;
    }

    public function resolve(?AiProvider $provider = null): AiProviderConfig
    {
        $target = $provider ?? $this->activeProvider();

        $setting = AiSetting::query()
            ->where('provider', $target->value)
            ->first();

        $storedModel = $this->normalize($setting?->model);
        $model = $storedModel ?? $target->defaultModel();
        $url = $target->requiresUrl() ? $this->normalize($setting?->url) : null;

        if (! $target->requiresKey()) {
            $origin = ($url !== null || $storedModel !== null) ? 'settings' : null;

            return new AiProviderConfig(
                provider: $target,
                apiKey: null,
                url: $url,
                model: $model,
                origin: $origin,
                undecryptable: false,
            );
        }

        if ($setting !== null && filled($setting->getRawOriginal('api_key'))) {
            try {
                $decrypted = $setting->api_key;
            } catch (DecryptException) {
                Log::warning('Stored AI API key could not be decrypted', [
                    'provider' => $target->value,
                ]);

                return new AiProviderConfig(
                    provider: $target,
                    apiKey: null,
                    url: $url,
                    model: $model,
                    origin: null,
                    undecryptable: true,
                );
            }

            $normalizedKey = $this->normalize($decrypted);
            if ($normalizedKey !== null) {
                return new AiProviderConfig(
                    provider: $target,
                    apiKey: $normalizedKey,
                    url: $url,
                    model: $model,
                    origin: 'settings',
                    undecryptable: false,
                );
            }
        }

        if ($target === AiProvider::Gemini) {
            $envKey = $this->envApiKey();
            if ($envKey !== null) {
                return new AiProviderConfig(
                    provider: $target,
                    apiKey: $envKey,
                    url: $url,
                    model: $model,
                    origin: 'env',
                    undecryptable: false,
                );
            }
        }

        return new AiProviderConfig(
            provider: $target,
            apiKey: null,
            url: $url,
            model: $model,
            origin: null,
            undecryptable: false,
        );
    }

    public function isConfigured(): bool
    {
        return $this->resolve()->isConfigured();
    }

    public function envApiKey(): ?string
    {
        return $this->normalize(config('prism.providers.gemini.api_key'));
    }

    public function storedModel(AiProvider $provider): ?string
    {
        $model = AiSetting::query()
            ->where('provider', $provider->value)
            ->value('model');

        return $this->normalize($model);
    }

    public function storedUrl(AiProvider $provider): ?string
    {
        if (! $provider->requiresUrl()) {
            return null;
        }

        $url = AiSetting::query()
            ->where('provider', $provider->value)
            ->value('url');

        return $this->normalize($url);
    }

    /**
     * @param  bool  $activate  False stores the values without changing which provider is in use.
     */
    public function save(AiProvider $provider, ?string $apiKey, ?string $url, ?string $model, bool $activate = true): void
    {
        $normalizedKey = $provider->requiresKey() ? $this->normalize($apiKey) : null;
        $normalizedUrl = $provider->requiresUrl() ? $this->normalize($url) : null;
        $normalizedModel = $this->normalize($model);

        DB::transaction(function () use ($provider, $normalizedKey, $normalizedUrl, $normalizedModel, $activate): void {
            $existing = AiSetting::query()
                ->where('provider', $provider->value)
                ->first();

            $encryptedKey = null;
            if ($provider->requiresKey()) {
                $encryptedKey = $normalizedKey !== null
                    ? Crypt::encryptString($normalizedKey)
                    : $existing?->getRawOriginal('api_key');
            }

            if ($activate) {
                DB::table('ai_settings')->update(['is_active' => false]);
            }

            // Replace via query builder so Eloquent never decrypts the old value when comparing attributes.
            AiSetting::query()
                ->where('provider', $provider->value)
                ->delete();

            $now = now();
            DB::table('ai_settings')->insert([
                'provider' => $provider->value,
                'api_key' => $encryptedKey,
                'url' => $normalizedUrl,
                'model' => $normalizedModel,
                'is_active' => $activate || ($existing?->is_active ?? false),
                'created_at' => $existing?->created_at ?? $now,
                'updated_at' => $now,
            ]);
        });
    }

    public function activate(AiProvider $provider): void
    {
        DB::transaction(function () use ($provider): void {
            DB::table('ai_settings')->update(['is_active' => false]);

            $updated = DB::table('ai_settings')
                ->where('provider', $provider->value)
                ->update([
                    'is_active' => true,
                    'updated_at' => now(),
                ]);

            if ($updated === 0) {
                $now = now();
                DB::table('ai_settings')->insert([
                    'provider' => $provider->value,
                    'api_key' => null,
                    'url' => null,
                    'model' => null,
                    'is_active' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        });
    }

    public function remove(AiProvider $provider): void
    {
        AiSetting::query()
            ->where('provider', $provider->value)
            ->update([
                'api_key' => null,
                'url' => null,
                'model' => null,
                'updated_at' => now(),
            ]);
    }

    /**
     * Display state for the settings screen. Never contains the key itself.
     *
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
    public function state(?AiProvider $provider = null): array
    {
        $active = $this->activeProvider();
        $target = $provider ?? $active;
        $config = $this->resolve($target);

        return [
            'provider' => $target->value,
            'active' => $target === $active,
            'configured' => $config->isConfigured(),
            'origin' => $config->origin,
            'model' => $config->model,
            'url' => $config->url,
            'undecryptable' => $config->undecryptable,
            'lastFour' => ($config->apiKey !== null && $config->apiKey !== '') ? mb_substr($config->apiKey, -4) : null,
            'hasEnvFallback' => $target === AiProvider::Gemini && $this->envApiKey() !== null,
        ];
    }

    private function normalize(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed !== '' ? $trimmed : null;
    }
}
