<?php

namespace App\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class EmailRead
{
    use Dispatchable, SerializesModels;

    public int $emailId;

    public int $sourceId;

    public ?int $userId;

    public function __construct(int $emailId, int $sourceId, ?int $userId = null)
    {
        $this->emailId = $emailId;
        $this->sourceId = $sourceId;
        $this->userId = $userId ?? auth()->id();
    }
}
