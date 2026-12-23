<?php

return [
    'enabled' => env('WO_MAIL_ENABLED', false),
    'rbs_enabled' => env('WO_MAIL_RBS_ENABLED', true),
    'rbs_start_at' => env('WO_MAIL_RBS_START_AT'),
    'gpon_enabled' => env('WO_MAIL_GPON_ENABLED', false),
    'start_at' => env('WO_MAIL_START_AT'),
    'timezone' => 'America/Argentina/Buenos_Aires',
    'to' => ['metrotelito@metrotel.com'],
    'gpon_to' => ['NOC.Tuenti@metrotel.com.ar'],
    'cc' => ['andresh.fernandez@tmoviles.com.ar', 'dario.alvez@tmoviles.com.ar'],
];
