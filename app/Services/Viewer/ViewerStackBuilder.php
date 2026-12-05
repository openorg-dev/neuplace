<?php

namespace App\Services\Viewer;

use App\Domain\Viewer\UpdateMetaResolver;
use App\Domain\Viewer\ViewerStack;
use Illuminate\Http\Request;

class ViewerStackBuilder
{
    protected UpdateMetaResolver $metaResolver;

    protected \App\Services\Pulse\EmailMetricsAggregator $metricsAggregator;

    public function __construct(
        UpdateMetaResolver $metaResolver,
        \App\Services\Pulse\EmailMetricsAggregator $metricsAggregator
    ) {
        $this->metaResolver = $metaResolver;
        $this->metricsAggregator = $metricsAggregator;
    }

    /**
     * Defines the navigation hierarchy.
     * Format: mode => parent_mode
     */
    protected array $hierarchy = [
        'saved' => 'updates',
        'recently-read' => 'updates',
        'trash' => 'updates',
        'unread' => 'updates',
        'search' => 'updates',
        'settings' => 'updates',
        'sources' => 'updates',
        'discoveries' => 'sources',
        'favorites' => 'updates',
        'watchlist' => 'updates',
    ];

    public function buildFromRequest(Request $request): ViewerStack
    {
        $mode = $this->extractMode($request);
        $publicId = $request->route('publicId');

        $stack = new ViewerStack;

        // 1. Build the mode chain (path to root)
        $chain = $this->resolveModeChain($mode, $request);

        // 2. Resolve target metadata if it's a detail view
        $meta = $publicId ? $this->metaResolver->resolve($publicId) : null;
        $selectedId = $meta['id'] ?? null;

        // 3. Push layers based on the chain
        foreach ($chain as $index => $m) {
            $isViewer = ($index > 0); // Layer 0 is always native, 1+ are modals
            $stack->push($this->buildListLayer($request, $m, $isViewer, $selectedId));
        }

        // 4. Push detail layer if publicId is present
        if (! empty($meta)) {
            $stack->push($this->wrapDetailLayer($meta, $mode));
        }

        return $stack;
    }

    /**
     * Determines the "bottom-most" mode that should be rendered natively by the controller.
     */
    public function getRootMode(Request $request): string
    {
        $mode = $this->extractMode($request);
        $chain = $this->resolveModeChain($mode, $request);

        return $chain[0] ?? 'updates';
    }

    /**
     * Traces the hierarchy back to the root ('updates').
     * Returns array ordered from root to target.
     */
    protected function resolveModeChain(string $targetMode, Request $request): array
    {
        $chain = [$targetMode];
        $current = $targetMode;

        while (isset($this->hierarchy[$current])) {
            $parent = $this->hierarchy[$current];
            array_unshift($chain, $parent);
            $current = $parent;
        }

        return array_values(array_unique($chain));
    }

    /**
     * Extracts the intended mode from the request.
     */
    protected function extractMode(Request $request): string
    {
        $route = $request->route();
        $mode = $route->parameter('mode') ?? $route->defaults['mode'] ?? 'updates';

        if ($route->getName() && str_contains($route->getName(), 'settings')) {
            return 'settings';
        }

        // Detect 'sources' context from slug if mode is default
        if ($mode === 'updates' && $request->route('source')) {
            return 'sources';
        }

        return $mode;
    }

    protected function wrapDetailLayer(array $meta, string $mode): array
    {
        return \App\Services\Viewer\SourcePayloadBuilder::build($meta['sourceId'], [
            'type' => 'iframe',
            'title' => $meta['title'],
            'id' => $meta['id'],
            'publicId' => $meta['publicId'],
            'context' => $mode,
            'url' => \App\Support\EmailRenderUrl::generate($meta['publicId'], auth()->id()),
            'originalUrl' => \App\Support\OriginalUrl::forPublicId($meta['publicId']),
            'uniqueKey' => 'layer-detail-'.$meta['publicId'],
            'isSaved' => $meta['isSaved'],
            'hasNext' => true,
            'hasPrev' => true,
            'formatted_date' => $meta['formatted_date'] ?? null,
        ]);
    }

    protected function buildListLayer(Request $request, string $mode, bool $isViewer = false, ?int $selectedId = null): array
    {
        $context = $this->extractContext($request);
        if ($selectedId) {
            $context['selected_id'] = $selectedId;
        }

        // Define route name based on mode and whether it's for an iframe viewer
        $routeName = match ($mode) {
            'search' => $isViewer ? 'search.viewer' : 'search.index',
            'saved' => $isViewer ? 'saved.viewer' : 'saved.index',
            'recently-read' => $isViewer ? 'recently-read.viewer' : 'recently-read.index',
            'trash' => $isViewer ? 'trash.viewer' : 'trash.index',
            'unread' => $isViewer ? 'unread.viewer' : 'unread.index',
            'sources' => $isViewer
            ? (isset($context['source']) ? 'sources.viewer' : 'viewer.sources.index')
            : 'sources.index',
            'settings' => $isViewer ? 'settings.viewer' : 'settings.index',
            'discoveries' => $isViewer ? 'discoveries.viewer' : 'discoveries.index',
            'favorites' => $isViewer ? 'favorites.viewer' : 'feed.favorites',
            'watchlist' => $isViewer ? 'watchlist.viewer' : 'feed.watchlist',
            default => $isViewer ? 'updates.viewer' : 'updates.index',
        };

        // Prepare context params for route helper
        $params = $context;
        $url = route($routeName, $params);

        $titles = [
            'search' => 'Search',
            'saved' => 'Saved',
            'recently-read' => 'Recently Read',
            'trash' => 'Trash',
            'unread' => 'Unread',
            'sources' => (! empty($context['source']) ? ucfirst(is_string($context['source']) ? $context['source'] : 'Sources') : 'Sources'),
            'settings' => 'Settings',
            'discoveries' => 'New Discoveries',
            'favorites' => 'Favorites',
            'watchlist' => 'Watchlist',
            'updates' => 'Updates',
        ];

        $payload = [
            'type' => 'list',
            'title' => $titles[$mode] ?? 'Viewer',
            'context' => $mode,
            'url' => $url,
            'uniqueKey' => 'layer-'.($isViewer ? 'modal-' : 'root-').$mode.'-'.bin2hex(random_bytes(4)),
            'query' => $context['q'] ?? null,
            'sourceSlug' => is_string($context['source'] ?? null) ? $context['source'] : (($context['source']->slug ?? null)),
        ];

        if ($mode === 'sources' && ! empty($context['source'])) {
            $sourceModel = null;
            if (is_string($context['source'])) {
                $sourceModel = \App\Models\Source::where('slug', $context['source'])->first();
            } elseif ($context['source'] instanceof \App\Models\Source) {
                $sourceModel = $context['source'];
            }

            if ($sourceModel) {
                $payload = \App\Services\Viewer\SourcePayloadBuilder::build($sourceModel->id, $payload);
            }
        }

        return $payload;
    }

    protected function extractContext(Request $request): array
    {
        return [
            'q' => $request->query('q') ?? $request->query('query'),
            'filters' => $request->query('filters', []),
            'sort' => $request->query('sort'),
            'cursor' => $request->query('cursor'),
            'source' => $request->query('source') ?? $request->route('source')?->slug ?? $request->route('source'),
            'page' => $request->route('page'),
        ];
    }
}
