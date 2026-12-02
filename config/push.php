<?php

return [

    /*
    | Web Push (goal alerts on the phone). Generate a key pair once with
    | `php artisan push:keys` and keep it: changing it drops every subscription.
    | The Docker image generates and stores one in the data volume by itself.
    */

    'public_key' => env('VAPID_PUBLIC_KEY'),

    'private_key' => env('VAPID_PRIVATE_KEY'),

    // Contact for the push services: a mailto: or https: address.
    'subject' => env('VAPID_SUBJECT', 'mailto:'.env('MAIL_FROM_ADDRESS', 'hello@example.com')),

    // How long a push service keeps trying to deliver an alert, in seconds.
    'ttl' => 600,

];
