<?php

return [

    /*
    | Timezone used to show and type kickoff times. Dates are stored in UTC.
    */
    'timezone' => env('APP_DISPLAY_TIMEZONE', 'America/Sao_Paulo'),

    /*
    | Formations offered in the match form. Each must add up to 10 outfield players.
    */
    'formations' => ['4-3-3', '4-4-2', '4-2-3-1', '3-5-2', '3-4-3', '5-3-2', '4-1-4-1', '4-5-1'],

];
