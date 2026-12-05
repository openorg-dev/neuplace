<?php

namespace App\Livewire;

use App\Traits\DispatchableNotifications;
use App\Traits\HandlesComponentExceptions;
use Livewire\Component;

abstract class BaseComponent extends Component
{
    use DispatchableNotifications, HandlesComponentExceptions;
}
