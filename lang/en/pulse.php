<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Pulse Signal Engine Translations (v2.8)
    |--------------------------------------------------------------------------
    */

    'activity' => [
        'burst' => 'shared :count updates in the last :hours hours',
        'recent' => 'shared something new',
        'trending' => 'is trending today with :count updates',

        'rationale' => [
            'growth' => [
                'mild' => '↑ :ratio higher activity',
                'medium' => '↑ :ratio significant spike',
                'high' => '↑ :ratio extreme activity',
            ],
            'behavior' => [
                'affinity' => 'Based on interactions',
            ],
            'anomaly' => [
                'spike' => 'Unusual activity pattern',
            ],
            'temporal' => [
                'recent' => 'Shared recently',
            ],
        ],
    ],

    'source' => [
        'comeback' => 'is back after :days days',
        'ghost' => 'has been quiet for :days days',
        'ghosting' => 'is rarely opened lately',
        'morning' => 'shared their first post today',
        'inactive' => 'has been inactive for over 3 weeks',
        'new_source' => 'was just added and has :count updates ready',
        'unread_overload' => 'has accumulated :count unread updates',

        'rationale' => [
            'temporal' => [
                'silence' => 'Inactive for :days days',
                'first' => 'First update of the day',
                'new_source' => 'Brand new source',
            ],
            'behavior' => [
                'overload' => 'High unread volume (:count items)',
                'ghosting' => 'Low engagement (:rate% read)',
            ],
        ],
    ],

    'user' => [
        'unread' => 'You have :count unread updates waiting',
        'forgotten_saved' => 'You have :count saved updates from over 2 days ago remaining unread',

        'rationale' => [
            'behavior' => [
                'patterns' => 'Based on reading patterns',
            ],
            'forgotten' => 'Saved to read later',
        ],
    ],

    'behavior' => [
        'consistent' => 'You consistently engage with :source',
        'missed_high_value' => 'You missed :count important updates from :source',
        'rationale' => [
            'consistent' => '↑ High engagement score of :score',
            'high_value' => '↑ :count unread updates of high importance',
        ],
    ],

    'growth' => [
        'emerging' => 'is showing significant growth patterns',
        'rationale' => [
            'emerging' => [
                'mild' => '↑ :ratio above usual baseline',
                'medium' => '↑ :ratio significant activity increase',
                'high' => '↑ :ratio extraordinary growth spike',
            ],
        ],
    ],

    'system' => [
        'rationale' => [
            'generic' => [
                'stable' => 'Reliable source activity',
                'consistent' => 'Consistent delivery pattern',
            ],
        ],
    ],

    'youtube' => [
        'new_channels' => ':channels',
        'rationale' => [
            'new_channels' => 'New channel discoveries',
        ],
    ],
];
