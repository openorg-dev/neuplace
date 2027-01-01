<?php

declare(strict_types=1);

namespace App\Livewire\Settings;

use App\Models\McpToken;
use App\Services\Tagging\TaggingVocabulary;
use App\Traits\WithAuthorizationChecks;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Livewire\Component;

class McpTokens extends Component
{
    use WithAuthorizationChecks;

    public string $name = '';

    /**
     * @var array<int, string>
     */
    public array $selectedTopics = [];

    public string $expiry = '90';

    public bool $includeEmailText = false;

    /**
     * Held outside Livewire's serialized state so the plain secret renders once.
     */
    private ?string $createdPlainSecret = null;

    public function createToken(TaggingVocabulary $vocabulary): void
    {
        $this->authorize('ce-admin');
        $this->checkRateLimit('mcp_token_create', 20, 60);

        $validTopicKeys = $vocabulary->topicKeys();

        $validated = $this->validate([
            'name' => ['required', 'string', 'max:80'],
            'selectedTopics' => ['required', 'array', 'min:1'],
            'selectedTopics.*' => ['required', 'string', Rule::in($validTopicKeys)],
            'expiry' => ['required', 'string', Rule::in(['30', '90', '365', 'never'])],
            'includeEmailText' => ['boolean'],
        ], [
            'selectedTopics.required' => __('Select at least one topic.'),
            'selectedTopics.min' => __('Select at least one topic.'),
        ]);

        $plainSecret = McpToken::generateSecret();
        $expiresAt = $validated['expiry'] === 'never'
            ? null
            : now()->addDays((int) $validated['expiry']);

        McpToken::create([
            'user_id' => Auth::id(),
            'name' => trim($validated['name']),
            'token_hash' => McpToken::hashSecret($plainSecret),
            'last_four' => substr($plainSecret, -4),
            'topics' => array_values(array_unique($validated['selectedTopics'])),
            'include_email_text' => (bool) $validated['includeEmailText'],
            'expires_at' => $expiresAt,
        ]);

        $this->createdPlainSecret = $plainSecret;
        $this->reset(['name', 'selectedTopics', 'includeEmailText']);
        $this->expiry = '90';

        $this->dispatch('modal-close', name: 'mcp-create-token');
    }

    public function revokeToken(int $tokenId): void
    {
        $this->authorize('ce-admin');
        $this->checkRateLimit('mcp_token_revoke', 30, 60);

        $token = McpToken::query()
            ->where('user_id', Auth::id())
            ->whereNull('revoked_at')
            ->findOrFail($tokenId);

        $token->revoke();
    }

    public function mount(): void
    {
        $this->authorize('ce-admin');
    }

    public function render(TaggingVocabulary $vocabulary): View
    {
        $tokens = McpToken::query()
            ->where('user_id', Auth::id())
            ->whereNull('revoked_at')
            ->latest()
            ->get();

        return view('livewire.settings.mcp-tokens', [
            'tokens' => $tokens,
            'availableTopics' => config('tagging.topics', []),
            'vocabulary' => $vocabulary,
            'createdSecret' => $this->createdPlainSecret,
            'mcpEndpoint' => url('/mcp'),
        ]);
    }
}
