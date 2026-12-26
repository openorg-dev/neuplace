<?php

namespace App\Http\Controllers;

use App\Models\SourceFeedback;
use App\Services\NotificationService;
use Illuminate\Http\Request;

class SourceFeedbackController extends Controller
{
    public function store(Request $request)
    {
        $data = $request->validate([
            'source_id' => 'required|exists:sources,id',
            'tagging_status' => 'required|string|in:valid,not_valid',
            'domain_status' => 'required|string|in:valid,not_valid',
            'user_feedback' => [
                'nullable',
                'string',
                'max:255',
                function ($attr, $value, $fail) use ($request) {
                    if (
                        ($request->tagging_status === 'not_valid' ||
                          $request->domain_status === 'not_valid') &&
                        empty($value)
                    ) {
                        $fail('Feedback is required when tagging or domain is not valid.');
                    }
                },
            ],
        ]);

        // user_id ekle
        $data['user_id'] = auth()->id();

        $feedback = SourceFeedback::create($data);

        app(NotificationService::class)->notify(
            userId: auth()->id(),
            type: 'source.feedback_received',
            message: 'Feedback submitted successfully!',
            displayMode: 'toast',
            dedupKey: "source.feedback.{$data['user_id']}.{$data['source_id']}"
        );

        return response()->json([
            'status' => 'success',
            'feedback' => $feedback,
        ]);
    }
}
