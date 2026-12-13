<?php

return [
    'wssei' => [
        'base_url' => env('WSSEI_BASE_URL'),
        'token' => env('WSSEI_TOKEN'),
        'unit_id' => env('WSSEI_UNIT_ID'),
        'timeout' => (int) env('WSSEI_TIMEOUT', 15),
    ],
];

