<?php

namespace App\Enums;

enum SourceStatus: string
{
    case Active = 'active';
    case Muted = 'disabled';
    case Pinned = 'pinned';
}
