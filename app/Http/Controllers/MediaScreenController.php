<?php

namespace App\Http\Controllers;

use App\Events\MediaPlayRequested;
use App\Services\EntitlementService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

class MediaScreenController extends Controller
{
    public function __construct(private EntitlementService $entitlements) {}

    public function show(Request $request): View
    {
        abort_unless($this->entitlements->canUseMediaScreen($request->user()), 403);

        return view('media.screen');
    }

    public function play(Request $request): Response
    {
        abort_unless($this->entitlements->canUseMediaScreen($request->user()), 403);

        $validated = $request->validate([
            'video_id' => ['required', 'string', 'regex:/^[A-Za-z0-9_-]{11}$/'],
            'request_id' => ['required', 'string', 'regex:/^[A-Za-z0-9-]{8,64}$/'],
        ]);

        MediaPlayRequested::dispatch($request->user()->id, $validated['video_id'], $validated['request_id']);

        return response()->noContent();
    }
}
