<?php

return [

    /*
    |--------------------------------------------------------------------------
    | WhatsApp Notification Gateway
    |--------------------------------------------------------------------------
    |
    | Supported drivers:
    |   - "fonnte" : Cloud HTTP API (works on Vercel & localhost; link sender
    |                number 087789714031 via QR in Fonnte dashboard)
    |   - "local"  : Custom/self-hosted HTTP endpoint (e.g. local Node.js bot)
    |   - "log"    : Dry-run mode, logs outgoing messages without sending
    |
    */

    'enabled' => filter_var(env('WHATSAPP_ENABLED', false), FILTER_VALIDATE_BOOLEAN),

    'driver' => env('WHATSAPP_DRIVER', 'fonnte'),

    'sender_number' => env('WHATSAPP_SENDER_NUMBER', '087789714031'),

    // Fonnte API token (or Bearer/custom token for HTTP gateway)
    'token' => env('WHATSAPP_TOKEN', ''),

    // Endpoint override (defaults to Fonnte API for 'fonnte' driver)
    'endpoint' => env('WHATSAPP_ENDPOINT', 'https://api.fonnte.com/send'),

    // Optional public base URL override for receipt tracking links inside WA messages
    // (useful when testing on localhost while opening links on phone via LAN IP / ngrok)
    'public_url' => env('WHATSAPP_PUBLIC_URL', ''),

];
