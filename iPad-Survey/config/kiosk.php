<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Kiosk pairing lifetime
    |--------------------------------------------------------------------------
    |
    | How long a paired iPad stays paired, in minutes. This is separate from
    | the admin session lifetime so a kiosk can cover a full event day.
    |
    */

    'pairing_lifetime_minutes' => (int) env('KIOSK_PAIRING_LIFETIME_MINUTES', 1440),

    'cookie' => 'kiosk_pairing',

];
