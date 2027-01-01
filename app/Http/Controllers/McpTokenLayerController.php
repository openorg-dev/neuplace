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

        $tokenModel = McpToken::query()
            ->where('user_id', $request->user()->id)
            ->whereNull('revoked_at')
            ->findOrFail($token);

        return $this->renderLayer($request, $tokenModel);
    }

    private function authorizeLayerAccess(Request $request): void
    {
        abort_unless(config('neuplace.mcp', true), 404);
        abort_unless($request->user()?->can('ce-admin'), 403);
    }

    private function renderLayer(Request $request, ?McpToken $token = null): ViewContract
    {
        $title = $token ? __('Edit MCP token') : __('Create MCP token');

        if ($request->has('fragment') || $request->ajax()) {
            return view('settings.mcp-token-panel', [
                'tokenId' => $token?->id,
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
            'url' => $token
                ? route('settings.mcp-tokens.edit', $token->id)
                : route('settings.mcp-tokens.create'),
            'historyPath' => $token
                ? "/settings/mcp-tokens/{$token->id}/edit"
                : '/settings/mcp-tokens/create',
            'uniqueKey' => 'layer-mcp-token-'.bin2hex(random_bytes(4)),
        ];

        View::share('viewerDeepLinkStack', $stack);

        return view('updates.index', ['mode' => $mode]);
    }
}
