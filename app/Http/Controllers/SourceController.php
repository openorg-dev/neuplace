<?php

namespace App\Http\Controllers;

use App\Services\SourceService;
use App\Services\UpdateService;
use Illuminate\Http\Request;

class SourceController extends Controller
{
    protected SourceService $sourceService;

    protected UpdateService $updateService;

    public function __construct(SourceService $sourceService, UpdateService $updateService)
    {
        $this->sourceService = $sourceService;
        $this->updateService = $updateService;
    }

    /**
     * Sources Explorer entry point; opens the source list modal over the Dashboard.
     */
    public function index(Request $request)
    {
        $stack = app(\App\Services\Viewer\ViewerStackBuilder::class)
            ->buildFromRequest($request);

        $stackArray = $stack->toArray();
        $backgroundMode = app(\App\Services\Viewer\ViewerStackBuilder::class)->getRootMode($request);

        \Illuminate\Support\Facades\View::share('viewerDeepLinkStack', $stackArray);

        return view('updates.index', [
            'mode' => $backgroundMode,
        ]);
    }

    /**
     * Deep-link detail page showing the latest updates for a source (e.g. /sources/u8-team/latest).
     */
    public function quickView(Request $request, $slug)
    {
        return $this->renderSourceDetailView($request, $slug);
    }

    /**
     * Shared builder for the source detail view (modal + background).
     */
    private function renderSourceDetailView(Request $request, $slug)
    {
        $stack = app(\App\Services\Viewer\ViewerStackBuilder::class)
            ->buildFromRequest($request);

        $backgroundMode = app(\App\Services\Viewer\ViewerStackBuilder::class)->getRootMode($request);

        \Illuminate\Support\Facades\View::share('viewerDeepLinkStack', $stack->toArray());

        return view('updates.index', [
            'mode' => $backgroundMode,
        ]);
    }

    /**
     * Loads the Stack Viewer (iframe/fragment) update list for a source.
     */
    public function viewerForSource(Request $request, $slug)
    {
        // $source = \App\Models\Source::where('slug', $slug)->firstOrFail();

        $userId = $request->user()->id;

        $selectedId = $request->query('selected_id');

        $sourceModel = \App\Models\Source::where('slug', $slug)->first();

        if (! $sourceModel || $request->user()->cannot('view', $sourceModel)) {
            // Return a graceful empty state within the viewer layout
            return view('sources.viewer-error', [
                'title' => 'Source Unavailable',
                'message' => 'This source has been removed or you no longer have access to it.',
            ]);
        }

        $source = $this->sourceService->getUserSourceForViewer($userId, $sourceModel, true);

        return view('sources.viewer', [
            'source' => $source,
            'selectedId' => $selectedId,
        ]);
    }

    public function latestFragment(Request $request, \App\Models\Source $source)
    {
        $authorized = $request->user()?->can('view', $source) ?? false;

        return view('sources.reader-latest-fragment', [
            'source' => $source,
            'currentId' => $request->query('current_id'),
            'authorized' => $authorized,
        ]);
    }

    public function edit(Request $request, \App\Models\Source $source)
    {
        abort_unless($request->user()?->can('update', $source), 403);

        if ($request->has('fragment') || $request->ajax()) {
            return view('sources.edit-panel', compact('source'));
        }

        // Underlying layers are built via the source's own builder so closing Edit preserves page layout.
        $sourceRequest = Request::create(route('sources.quickView', $source->slug));
        $sourceRequest->setUserResolver(fn () => $request->user());
        $sourceRequest->setRouteResolver(fn () => app('router')->getRoutes()->match($sourceRequest));

        $builder = app(\App\Services\Viewer\ViewerStackBuilder::class);
        $stack = $builder->buildFromRequest($sourceRequest)->toArray();
        $mode = $builder->getRootMode($sourceRequest);

        $stack[] = [
            'type' => 'list',
            'overlay' => true,
            'title' => 'Edit Source',
            'url' => route('sources.edit', $source->id),
            'historyPath' => "/sources/{$source->id}/edit",
            'uniqueKey' => 'layer-edit-'.bin2hex(random_bytes(4)),
        ];

        \Illuminate\Support\Facades\View::share('viewerDeepLinkStack', $stack);

        return view('updates.index', ['mode' => $mode]);
    }
}
