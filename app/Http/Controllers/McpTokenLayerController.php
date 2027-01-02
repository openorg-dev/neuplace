<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\McpToken;
use App\Services\Viewer\ViewerStackBuilder;
use Illuminate\Contracts\View\View as ViewContract;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\View;

class McpTokenLayerController extends Controller
{
    public function create(Request $request): ViewContract
    {
        $this->authorizeLayerAccess($request);

        return $this->renderLayer($request);
    }

    public function edit(Request $request, int $token): ViewContract
    {
        $this->authorizeLayerAccess($request);

        // Inside the app a failed fragment leaves the layer blank, so the form says the token is gone.
        if ($this->wantsFragment($request)) {
            return $this->renderLayer($request, $token);
        }

        McpToken::query()
            ->where('user_id', $request->user()->id)
            ->whereNull('revoked_at')
            ->findOrFail($token);

        return $this->renderLayer($request, $token);
    }

    private function authorizeLayerAccess(Request $request): void
    {
        abort_unless(config('neuplace.mcp', true), 404);
        abort_unless($request->user()?->can('ce-admin'), 403);
    }

    private function wantsFragment(Request $request): bool
    {
        return $request->has('fragment') || $request->ajax();
    }

    private function renderLayer(Request $request, ?int $tokenId = null): ViewContract
    {
        $title = $tokenId ? __('Edit MCP token') : __('Create MCP token');

        if ($this->wantsFragment($request)) {
            return view('settings.mcp-token-panel', [
                'tokenId' => $tokenId,
                'title' => $title,
            ]);
        }

        // Underlying layers are built via Settings System so closing the overlay returns there.
        $settingsRequest = Request::create(route('settings.index', ['page' => 'system']));
        $settingsRequest->setUserResolver(fn () => $request->user());
        $settingsRequest->setRouteResolver(fn () => app('router')->getRoutes()->match($settingsRequest));

        $builder = app(ViewerStackBuilder::class);
        $stack = $builder->buildFromRequest($settingsRequest)->toArray();
        $mode = $builder->getRootMode($settingsRequest);

        $stack[] = [
            'type' => 'list',
            'overlay' => true,
            'title' => $title,
            'url' => $tokenId
                ? route('settings.mcp-tokens.edit', $tokenId)
                : route('settings.mcp-tokens.create'),
            'historyPath' => $tokenId
                ? "/settings/mcp-tokens/{$tokenId}/edit"
                : '/settings/mcp-tokens/create',
            'uniqueKey' => 'layer-mcp-token-'.bin2hex(random_bytes(4)),
        ];

        View::share('viewerDeepLinkStack', $stack);

        return view('updates.index', ['mode' => $mode]);
    }
}
