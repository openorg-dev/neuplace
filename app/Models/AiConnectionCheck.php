<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\AiConnectionProblem;
use Illuminate\Database\Eloquent\Model;

/**
 * Stores the latest connection health check result per AI provider.
 */
class AiConnectionCheck extends Model
{
    protected $fillable = [
        'provider',
        'fingerprint',
        'ok',
        'problem',
        'checked_at',
    ];

    protected $hidden = [
        'fingerprint',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'ok' => 'boolean',
            'problem' => AiConnectionProblem::class,
            'checked_at' => 'datetime',
        ];
    }
}
