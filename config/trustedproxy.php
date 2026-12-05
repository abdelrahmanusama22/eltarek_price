<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Trusted Proxies
    |--------------------------------------------------------------------------
    |
    | Set TRUSTED_PROXIES to '*' or a comma-separated list of proxy IPs/CIDRs
    | when running behind Nginx, Cloudflare, or a load balancer so HTTPS
    | detection ($request->isSecure()) and client IP throttling are accurate.
    | Leave empty when not behind a reverse proxy to block header spoofing.
    |
    */

    'proxies' => env('TRUSTED_PROXIES') ?: null,

];
