<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;

class SourceFeedback extends Model
{
    protected $table = 'source_feedbacks';

    protected $fillable = [
        'source_id',
        'user_id',
        'tagging_status',
        'domain_status',
        'user_feedback',
        'status',
        'status_message',
        'last_processed',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function source()
    {
        return $this->belongsTo(Source::class);
    }

    public function markProcessing(string $message): void
    {
        $this->update([
            'status' => 'processing',
            'status_message' => $message,
        ]);
    }

    public function markSuccess(string $message = 'Process success'): void
    {
        $this->update([
            'status' => 'success',
            'status_message' => $message,
            'last_processed' => Carbon::now(),
        ]);
    }

    public function markFailed(string $message = 'Process failed'): void
    {
        $this->update([
            'status' => 'failed',
            'status_message' => $message,
            'last_processed' => Carbon::now(),
        ]);
    }
}
