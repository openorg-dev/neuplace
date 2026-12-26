<?php

namespace App\Http\Controllers;

use App\Contracts\UpdateQueryService;
use App\Models\Source;
use App\Services\SourceService;
use App\Services\Viewer\ViewerStackBuilder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\View;

class UpdateController extends Controller
{
    protected UpdateQueryService $queryService;

    protected SourceService $sourceService;

    public function __construct(
        SourceService $sourceService,
        UpdateQueryService $queryService
    ) {
        $this->sourceService = $sourceService;
        $this->queryService = $queryService;
    }

    public function index(Request $request)
    {
        $stack = app(ViewerStackBuilder::class)
            ->buildFromRequest($request);

        $backgroundMode = app(ViewerStackBuilder::class)->getRootMode($request);

        View::share('viewerDeepLinkStack', $stack->toArray());

        return view('updates.index', [
            'mode' => $backgroundMode,
        ]);
    }

    public function show(Request $request)
    {
        $stack = app(ViewerStackBuilder::class)
            ->buildFromRequest($request);

        $backgroundMode = app(ViewerStackBuilder::class)->getRootMode($request);

        View::share('viewerDeepLinkStack', $stack->toArray());

        return view('updates.index', [
            'mode' => $backgroundMode,
            'publicId' => $request->route('publicId'),
        ]);
    }

    public function showFromSource(Request $request, $sourceSlug, $publicId)
    {
        $source = Source::where('slug', $sourceSlug)
            ->withUserSettings(auth()->id())
            ->firstOrFail();

        if ($publicId === 'undefined') {
            return redirect()->route('sources.quickView', ['source' => $sourceSlug]);
        }

        $stack = app(ViewerStackBuilder::class)
            ->buildFromRequest($request);

        $backgroundMode = app(ViewerStackBuilder::class)->getRootMode($request);

        View::share('viewerDeepLinkStack', $stack->toArray());

        $viewName = ($backgroundMode === 'sources') ? 'sources.index' : 'updates.index';

        return view($viewName, [
            'source' => $source,
            'mode' => $backgroundMode,
            'publicId' => $publicId,
        ]);
    }
}
