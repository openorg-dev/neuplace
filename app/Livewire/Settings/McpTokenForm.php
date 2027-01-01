<?php

declare(strict_types=1);

namespace App\Livewire\Settings;

use App\Models\McpToken;
use App\Services\Tagging\TaggingVocabulary;
use App\Traits\WithAuthorizationChecks;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Component;

class McpTokenForm extends Component
{
    use WithAuthorizationChecks;

    public string $name = '';

    /**
     * @var array<int, string>
     */
    public array $selectedCollections = McpToken::DEFAULT_COLLECTIONS;

    public string $expiry = '90';

    public bool $includeGmail = false;

    public bool $gmailConsent = false;

    #[Locked]
    public ?int $editingTokenId = null;

    /** The consent tick came from the token when the form opened, not from the user. */
    #[Locked]
    public bool $consentPrefilled = false;

    #[Locked]
    public bool $created = false;

    /** The token was revoked or does not exist for this user; the form says so instead of failing. */
    #[Locked]
    public bool $missing = false;

    /**
     * Held outside Livewire's serialized state so the plain secret renders once.
     */
    private ?string $createdPlainSecret = null;

    public function mount(?int $tokenId = null, ?TaggingVocabulary $vocabulary = null): void
    {
        $this->authorize('ce-admin');

        if ($tokenId === null) {
            return;
        }

        $vocabulary ??= app(TaggingVocabulary::class);
        $token = $this->findOwnedActiveToken($tokenId);

        if (! $token) {
            $this->markMissing();

            return;
        }

        $rawCollections = is_array($token->collections) ? $token->collections : [];
        $autoTagging = Auth::user()->usesAutoTagging();

        $collections = array_values(array_filter(
            $rawCollections,
            static function (mixed $key) use ($autoTagging, $vocabulary): bool {
                if (! is_string($key)) {
                    return false;
                }

                if (in_array($key, McpToken::FIXED_COLLECTIONS, true)) {
                    return true;
                }

                return $autoTagging && $vocabulary->isValidTopic($key);
            },
        ));

        $includesGmail = $token->includesGmail();

        $this->editingTokenId = $token->id;
        $this->name = $token->name;
        $this->selectedCollections = $collections;
        $this->includeGmail = $includesGmail;
        $this->gmailConsent = $includesGmail;
        $this->consentPrefilled = $includesGmail;
    }

    public function updatedIncludeGmail(bool $value): void
    {
        $this->consentPrefilled = false;

        if (! $value) {
            $this->gmailConsent = false;
            $this->resetErrorBag('gmailConsent');
        }
    }

    public function saveToken(TaggingVocabulary $vocabulary): void
    {
        if ($this->created || $this->missing) {
            return;
        }

        if ($this->editingTokenId !== null) {
            $this->updateToken($vocabulary);

            return;
        }

        $this->createToken($vocabulary);
    }

    public function render(): View
    {
        return view('livewire.settings.mcp-token-form', [
            'fixedCollections' => McpToken::fixedCollectionLabels(),
            'autoTaggingEnabled' => Auth::user()?->usesAutoTagging() ?? false,
            'availableTopics' => config('tagging.topics', []),
            'createdSecret' => $this->createdPlainSecret,
            'mcpEndpoint' => url('/mcp'),
        ]);
    }

    private function createToken(TaggingVocabulary $vocabulary): void
    {
        $this->authorize('ce-admin');
        $this->checkRateLimit('mcp_token_create', 20, 60);

        $validated = $this->validate([
            ...$this->sharedValidationRules($vocabulary),
            'expiry' => ['required', 'string', Rule::in(['30', '90', '365', 'never'])],
        ], $this->sharedValidationMessages());

        $plainSecret = McpToken::generateSecret();
        $expiresAt = $validated['expiry'] === 'never'
            ? null
            : now()->addDays((int) $validated['expiry']);

        McpToken::create([
            'user_id' => Auth::id(),
            'name' => trim($validated['name']),
            'token_hash' => McpToken::hashSecret($plainSecret),
            'last_four' => substr($plainSecret, -4),
            'collections' => array_values(array_unique($validated['selectedCollections'])),
            'gmail_consented_at' => $validated['includeGmail'] ? now() : null,
            'expires_at' => $expiresAt,
        ]);

        $this->createdPlainSecret = $plainSecret;
        $this->created = true;
        $this->resetForm();

        $this->dispatch('mcp-tokens-changed');
    }

    private function updateToken(TaggingVocabulary $vocabulary): void
    {
        $this->authorize('ce-admin');
        $this->checkRateLimit('mcp_token_update', 30, 60);

        $token = $this->findOwnedActiveToken((int) $this->editingTokenId);

        if (! $token) {
            $this->markMissing();

            return;
        }

        $autoTagging = Auth::user()->usesAutoTagging();

        $keptTopics = array_values(array_filter(
            is_array($token->collections) ? $token->collections : [],
            static fn (mixed $key): bool => is_string($key) && $vocabulary->isValidTopic($key),
        ));

        // Gmail was turned off elsewhere while this form was open: the old tick no longer counts.
        if ($this->consentPrefilled && ! $token->includesGmail()) {
            $this->gmailConsent = false;
            $this->consentPrefilled = false;
        }

        $allowEmptyCollections = ! $autoTagging && $keptTopics !== [];

        $validated = $this->validate(
            $this->sharedValidationRules($vocabulary, $allowEmptyCollections),
            $this->sharedValidationMessages(),
        );

        $collections = $validated['selectedCollections'] ?? [];

        // Topics are hidden from the form while auto-tagging is off; keep the token's
        // valid topics so they come back when it is turned on again, while dropping removed ones.
        if (! $autoTagging) {
            $collections = [...array_intersect($collections, McpToken::FIXED_COLLECTIONS), ...$keptTopics];
        }

        $gmailConsentedAt = $validated['includeGmail']
            ? ($token->gmail_consented_at ?? now())
            : null;

        $token->update([
            'name' => trim($validated['name']),
            'collections' => array_values(array_unique($collections)),
            'gmail_consented_at' => $gmailConsentedAt,
        ]);

        $this->dispatch('mcp-tokens-changed');
        $this->dispatch('close-panel');
    }

    private function markMissing(): void
    {
        $this->missing = true;
        $this->dispatch('mcp-tokens-changed');
    }

    private function findOwnedActiveToken(int $tokenId): ?McpToken
    {
        return McpToken::query()
            ->where('user_id', Auth::id())
            ->whereNull('revoked_at')
            ->find($tokenId);
    }

    /**
     * @return array<string, mixed>
     */
    private function sharedValidationRules(TaggingVocabulary $vocabulary, bool $allowEmptyCollections = false): array
    {
        $validKeys = array_merge(
            McpToken::FIXED_COLLECTIONS,
            Auth::user()->usesAutoTagging() ? $vocabulary->topicKeys() : [],
        );

        return [
            'name' => ['required', 'string', 'max:80'],
            'selectedCollections' => $allowEmptyCollections ? ['nullable', 'array'] : ['required', 'array', 'min:1'],
            'selectedCollections.*' => ['required', 'string', Rule::in($validKeys)],
            'includeGmail' => ['boolean'],
            'gmailConsent' => $this->includeGmail ? ['accepted'] : ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    private function sharedValidationMessages(): array
    {
        return [
            'selectedCollections.required' => __('Select at least one collection.'),
            'selectedCollections.min' => __('Select at least one collection.'),
            'gmailConsent.accepted' => __('Confirm that you agree to share Gmail updates.'),
        ];
    }

    private function resetForm(): void
    {
        $this->editingTokenId = null;
        $this->reset(['name', 'includeGmail', 'gmailConsent', 'consentPrefilled']);
        $this->selectedCollections = McpToken::DEFAULT_COLLECTIONS;
        $this->expiry = '90';
    }
}
