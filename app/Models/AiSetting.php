<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Stores per-provider AI configuration managed from owner settings.
 */
class AiSetting extends Model
{
    protected $fillable = [
        'provider',
        'api_key',
        'url',
        'model',
        'is_active',
    ];

    protected $hidden = [
        'api_key',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'api_key' => 'encrypted',
            'is_active' => 'boolean',
        ];
    }
}
