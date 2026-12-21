<?php

return [

    /*
    |--------------------------------------------------------------------------
    | QRIS payment auto-confirmation
    |--------------------------------------------------------------------------
    |
    | How often the background job asks the gateway about orders that are still
    | marked as unpaid. Sixty seconds keeps the kitchen queue current without
    | hammering the gateway.
    |
    */

    'sync_interval_seconds' => (int) env('QRIS_SYNC_INTERVAL_SECONDS', 60),

    /*
    | How far back to look for unpaid orders. QRIS orders expire after 15
    | minutes, so anything older is left for the cashier to handle manually.
    */
    'sync_window_minutes' => (int) env('QRIS_SYNC_WINDOW_MINUTES', 30),

    /*
    |--------------------------------------------------------------------------
    | Midtrans QRIS Payment Gateway (Sandbox / Production)
    |--------------------------------------------------------------------------
    */
    'midtrans' => [
        'enabled' => filter_var(env('MIDTRANS_ENABLED', true), FILTER_VALIDATE_BOOLEAN),
        'key_name' => env('MIDTRANS_KEY_NAME', 'Capstone Kel 2'),
        'server_key' => env('MIDTRANS_SERVER_KEY', ''),
        'is_production' => filter_var(env('MIDTRANS_IS_PRODUCTION', false), FILTER_VALIDATE_BOOLEAN),
        'ca_bundle' => env('MIDTRANS_CA_BUNDLE', ''),
    ],

];
