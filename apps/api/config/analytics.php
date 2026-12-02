<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Product analytics
    |--------------------------------------------------------------------------
    |
    | Leave ANALYTICS_PROVIDER empty and nothing is rendered or sent.
    | posthog — ANALYTICS_KEY is the project API key. ANALYTICS_HOST is the
    |           ingestion host (default https://us.i.posthog.com).
    | ga4     — ANALYTICS_KEY is the measurement ID (G-XXXXXXXX).
    |           ANALYTICS_SECRET is the Measurement Protocol API secret
    |           used only for server-side events. The page still loads
    |           without it; server events are skipped until it is set.
    |
    */

    'provider' => env('ANALYTICS_PROVIDER'),

    'key' => env('ANALYTICS_KEY'),

    'host' => env('ANALYTICS_HOST', 'https://us.i.posthog.com'),

    'secret' => env('ANALYTICS_SECRET'),

];
