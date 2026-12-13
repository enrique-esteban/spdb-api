<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Trusted Proxies
    |--------------------------------------------------------------------------
    |
    | Proxies whose X-Forwarded-* headers are trusted, as a comma-separated
    | list of IPs or CIDR ranges ("*" trusts whoever calls). The Nuxt
    | frontend proxies /api, so without this every visitor would share
    | the frontend container's IP for rate limiting.
    |
    */

    'proxies' => env('TRUSTED_PROXIES'),

];
