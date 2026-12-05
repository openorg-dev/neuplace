<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Reminder extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'email_id',
        'remind_until',
    ];

    protected $casts = [
        'remind_until' => 'datetime',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function extractedEmail()
    {
        return $this->belongsTo(ExtractedEmail::class, 'email_id');
    }

    public function extractedEmailLight()
    {
        return $this->belongsTo(ExtractedEmail::class, 'email_id')
            ->select([
                'id',
                'message_id',
                'source_id',
                'sender_name',
                'sender_email',
                'sent_at',
                'subject',
                'created_at',
                'read_at',
            ]);
    }

    public function scopeActive($query)
    {
        return $query->where(function ($q) {
            $q->whereNull('remind_until')
                ->orWhere('remind_until', '>=', now());
        });
    }

    public function getIsExpiredAttribute()
    {
        return $this->remind_until && $this->remind_until->isPast();
    }
}
