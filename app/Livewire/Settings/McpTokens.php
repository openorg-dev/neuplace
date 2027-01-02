<?php

declare(strict_types=1);

namespace App\Livewire\Settings;

use App\Models\McpToken;
use App\Services\Tagging\TaggingVocabulary;
use App\Traits\WithAuthorizationChecks;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\On;
use Livewire\Component;

class McpTokens extends Component
{
    use WithAuthorizationChecks;

    #[On('mcp-tokens-changed')]
    public function refreshTokens(): void {}

    public function revokeToken(int $tokenId): void
    {
        $this->authorize('ce-admin');
        $this->checkRateLimit('mcp_token_revoke', 30, 60);

        // Already revoked elsewhere: nothing to do, and the list refreshes on this render.
        $this->findOwnedActiveToken($tokenId)?->revoke();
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

        $mcpEndpoint = url('/mcp');
        $parsedEndpoint = parse_url($mcpEndpoint);
        $scheme = strtolower((string) ($parsedEndpoint['scheme'] ?? ''));
        $host = strtolower((string) ($parsedEndpoint['host'] ?? ''));
        $showHttpsWarning = $scheme === 'http'
            && ! in_array($host, ['localhost', '127.0.0.1', '[::1]'], true);

        return view('livewire.settings.mcp-tokens', [
            'tokens' => $tokens,
            'autoTaggingEnabled' => Auth::user()?->usesAutoTagging() ?? false,
            'vocabulary' => $vocabulary,
            'showHttpsWarning' => $showHttpsWarning,
        ]);
    }

    private function findOwnedActiveToken(int $tokenId): ?McpToken
    {
        return McpToken::query()
            ->where('user_id', Auth::id())
            ->whereNull('revoked_at')
            ->find($tokenId);
    }
}
