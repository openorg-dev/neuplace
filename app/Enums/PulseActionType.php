<?php

namespace App\Enums;

enum PulseActionType: string
{
    case OPEN_SOURCE = 'open_source';
    case OPEN_URL = 'open_url';
    case INTENT = 'intent';
    case DISABLE_SOURCE = 'mute_source';
    case FAVORITE_SOURCE = 'favorite_source';
    case DISMISS = 'dismiss';
}
