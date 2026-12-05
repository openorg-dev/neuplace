<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\Tagging\TaggingVocabulary;
use Illuminate\Http\Request;

/**
 * Serves updates for a topic as a StackViewer layer.
 */
class TopicController extends Controller
{
    public function viewer(Request $request, string $topic)
    {
        // Return 404 for unknown keys instead of rendering an empty list with a fabricated title.
        if (! app(TaggingVocabulary::class)->isBrowsableTag($topic)) {
            abort(404);
        }

        return view('topics.viewer', [
            'topic' => $topic,
            'selectedId' => $request->query('selected_id'),
        ]);
    }
}
