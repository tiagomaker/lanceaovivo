<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Trusted Proxies
    |--------------------------------------------------------------------------
    |
    | Behind a reverse proxy that terminates HTTPS, trust its X-Forwarded-*
    | headers so absolute links (canonical, og:url, og:image) use the public
    | scheme and host. Comma-separated addresses, or "*" for any caller.
    | Read by Laravel's TrustProxies middleware.
    |
    */

    'proxies' => env('TRUSTED_PROXIES') ?: null,

];
