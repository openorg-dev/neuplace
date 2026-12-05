<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PulseEvent extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'insight_key',
        'source_id',
        'action_type',
        'status',
        'shown_at',
        'acted_at',
        'dismissed_at',
        'payload',
    ];

    protected $casts = [
        'shown_at' => 'datetime',
        'acted_at' => 'datetime',
        'dismissed_at' => 'datetime',
        'payload' => 'array',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function source(): BelongsTo
    {
        return $this->belongsTo(Source::class);
    }
}
