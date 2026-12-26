<?php

namespace App\Http\Controllers;

use App\Services\Viewer\ViewerStackBuilder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\View;

class SettingsController extends Controller
{
    public function index(Request $request, $page = null)
    {
        $stack = app(ViewerStackBuilder::class)
            ->buildFromRequest($request);

        $backgroundMode = app(ViewerStackBuilder::class)->getRootMode($request);

        View::share('viewerDeepLinkStack', $stack->toArray());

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
