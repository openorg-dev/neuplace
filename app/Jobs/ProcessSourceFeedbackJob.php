<?php

namespace App\Jobs;

use App\Models\Source;
use App\Models\SourceFeedback;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class ProcessSourceFeedbackJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    protected int $feedbackId;

    /**
     * Create a new job instance.
     */
    public function __construct(int $feedbackId)
    {
        $this->feedbackId = $feedbackId;
    }

    /**
     * Execute the job.
     */
    public function handle(): void
    {
        $feedback = SourceFeedback::find($this->feedbackId);

        if (! $feedback) {
            Log::warning('Feedback not found', ['id' => $this->feedbackId]);

            return;
        }

        $source = Source::find($feedback->source_id);

        if (! $source) {
            Log::warning('Source not found for feedback', ['feedback_id' => $this->feedbackId]);
            $feedback->markFailed('Source not found');

            return;
        }

        try {
            Log::info('Processing feedback', [
                'feedback_id' => $feedback->id,
                'source_id' => $source->id,
            ]);

            $feedback->markProcessing('Job started');

            // Tags now come from the closed taxonomy (ClassifySourceJob).
            // Feedback's tagging_status does not trigger re-classification yet.

            $feedback->markSuccess('Processed successfully');

            Log::info('Feedback processed successfully', [
                'feedback_id' => $feedback->id,
                'source_id' => $source->id,
            ]);
        } catch (\Throwable $e) {
            $feedback->markFailed($e->getMessage());

            Log::error('ProcessSourceFeedbackJob failed', [
                'feedback_id' => $feedback->id,
                'error' => $e->getMessage(),
            ]);

            throw $e;
        }
    }
}
