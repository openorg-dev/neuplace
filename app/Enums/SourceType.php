<?php

namespace App\Enums;

enum SourceType: string
{
    case Email = 'email';
    case Rss = 'rss';
}
