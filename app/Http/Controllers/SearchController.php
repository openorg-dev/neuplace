<?php

namespace App\Http\Controllers;

use App\Http\Requests\SearchRequest;
use App\Models\Source;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\View;

class SearchController extends Controller
{
    /**
     * Main search results entry point; opens the search modal over the current context.
     */
    public function index(SearchRequest $request)
    {
        $query = $request->query('q', $request->query('query', ''));

        $stack = app(\App\Services\Viewer\ViewerStackBuilder::class)
            ->buildFromRequest($request);

        $backgroundMode = app(\App\Services\Viewer\ViewerStackBuilder::class)->getRootMode($request);

        \Illuminate\Support\Facades\View::share('viewerDeepLinkStack', $stack->toArray());

        return view('updates.index', [
            'mode' => $backgroundMode,
            'query' => $query,
        ]);
    }

    /**
     * Handles direct/refreshed visits to /search/view/{id} with Dashboard, Search, and Detail layers.
     */
    public function showFromSearch(Request $request)
    {
        $stack = app(\App\Services\Viewer\ViewerStackBuilder::class)
            ->buildFromRequest($request);

        $backgroundMode = app(\App\Services\Viewer\ViewerStackBuilder::class)->getRootMode($request);

        \Illuminate\Support\Facades\View::share('viewerDeepLinkStack', $stack->toArray());

        return view('updates.index', [
            'mode' => $backgroundMode,
            'publicId' => $request->route('publicId'),
            'query' => $request->query('q', $request->query('query', '')),
        ]);
    }

    public function viewer(SearchRequest $request)
    {
        $validated = $request->validated();

        $sourceId = $request->query('source_id'); // Keeping manual query call for internal ID if passed
        $sourceName = $validated['source_name'] ?? null;
        $sourceSlug = $validated['source'] ?? null;

        if (! $sourceName && ($sourceId || $sourceSlug)) {
            $source = $sourceId
              ? Source::where('id', $sourceId)->whereHas('userSettings', fn ($q) => $q->where('user_id', Auth::id()))->first()
              : Source::where('slug', $sourceSlug)->whereHas('userSettings', fn ($q) => $q->where('user_id', Auth::id()))->first();

            if ($source) {
                $sourceId = $source->id;
                $setting = $source->userSettings()->where('user_id', Auth::id())->first();
                $sourceName = $setting?->custom_name ?? $source->source_name;
            }
        }

        return view('search.viewer', [
            'query' => $validated['q'] ?? $validated['query'] ?? '',
            'sourceId' => $sourceId,
            'sourceName' => $sourceName,
            'publicId' => $request->query('selected_id'),
        ]);
    }
}
