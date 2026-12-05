<?php

namespace App\Observers;

use App\Jobs\ProcessSourceFeedbackJob;
use App\Models\SourceFeedback;

class SourceFeedbackObserver
{
    /**
     * Handle the SourceFeedback "created" event.
     */
    public function created(SourceFeedback $sourceFeedback): void
    {
        ProcessSourceFeedbackJob::dispatch($sourceFeedback->id)->onQueue('default');
    }

    /**
     * Handle the SourceFeedback "updated" event.
     */
    public function updated(SourceFeedback $sourceFeedback): void
    {
        //
    }

    /**
     * Handle the SourceFeedback "deleted" event.
     */
    public function deleted(SourceFeedback $sourceFeedback): void
    {
        //
    }

    /**
     * Handle the SourceFeedback "restored" event.
     */
    public function restored(SourceFeedback $sourceFeedback): void
    {
        //
    }

    /**
     * Handle the SourceFeedback "force deleted" event.
     */
    public function forceDeleted(SourceFeedback $sourceFeedback): void
    {
        //
    }
}
