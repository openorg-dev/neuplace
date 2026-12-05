<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

class SettingsController extends Controller
{
    public function index(Request $request, $page = null)
    {
        $stack = app(\App\Services\Viewer\ViewerStackBuilder::class)
            ->buildFromRequest($request);

        $backgroundMode = app(\App\Services\Viewer\ViewerStackBuilder::class)->getRootMode($request);

        \Illuminate\Support\Facades\View::share('viewerDeepLinkStack', $stack->toArray());

        return view('updates.index', [
            'mode' => $backgroundMode,
        ]);
    }

    public function viewer(Request $request)
    {
        return view('settings.viewer', [
            'page' => $request->query('page') ?? $request->route('page'),
        ]);
    }
}
