<?php

return [

    /*
    | Timezone used to show and type kickoff times. Dates are stored in UTC.
    */
    'timezone' => env('APP_DISPLAY_TIMEZONE', 'America/Sao_Paulo'),

    /*
    | Count visits to the public pages for the site master's analytics.
    */
    'analytics' => (bool) env('ANALYTICS_ENABLED', true),

    /*
    | Formations offered in the match form. Each must add up to 10 outfield players.
    */
    'formations' => ['4-3-3', '4-4-2', '4-2-3-1', '3-5-2', '3-4-3', '5-3-2', '4-1-4-1', '4-5-1'],

    /*
    | Where channels (public sign-ups) live: meu.<main domain>/slug.
    */
    'hosted_domain' => env('HOSTED_DOMAIN', 'meu.'.(parse_url((string) env('APP_URL', 'http://localhost'), PHP_URL_HOST) ?: 'localhost')),

    /*
    | What one channel can hold. The main site has no limits. Automatic feeds
    | counts matches still to finish with narration from an online source on.
    */
    'channel_limits' => [
        'teams' => (int) env('CHANNEL_MAX_TEAMS', 60),
        'games' => (int) env('CHANNEL_MAX_GAMES', 300),
        'members' => (int) env('CHANNEL_MAX_MEMBERS', 10),
        'feeds' => (int) env('CHANNEL_MAX_FEEDS', 3),
    ],

];
