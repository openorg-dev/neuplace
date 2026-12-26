<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Snapshot lifetime (hours)
    |--------------------------------------------------------------------------
    |
    | How long the list a user is looking at (Pulse or Spotlight) is kept as a
    | snapshot before it is rebuilt from scratch.
    |
    */
    'snapshot_ttl_hours' => 6,

    /*
    |--------------------------------------------------------------------------
    | Banner quiet period (minutes)
    |--------------------------------------------------------------------------
    |
    | After a list is built or swapped, the "new items available" banner is
    | not offered again until this many minutes have passed. Items that become
    | eligible in the meantime are offered together afterwards.
    |
    */
    'banner_quiet_minutes' => 30,
];
