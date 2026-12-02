<?php

return [

    /*
    | Automatic match feeds. A feed polls an online source and fills the match
    | in by itself. The scheduler (`php artisan schedule:work`) runs
    | `feeds:sync` every minute; each feed has its own interval on top of that.
    */

    'enabled' => env('FEEDS_ENABLED', true),

    'timeout' => (int) env('FEEDS_HTTP_TIMEOUT', 10),

    // Feeds that keep failing back off and finally pause themselves.
    'max_failures' => 10,

    'providers' => [
        'espn' => [
            'label' => 'ESPN',
            'base_url' => env('FEEDS_ESPN_BASE_URL', 'https://site.api.espn.com/apis/site/v2/sports/soccer'),
        ],
        'ge' => ['label' => 'ge'],
        'uol' => ['label' => 'UOL'],
    ],

    /*
    | Competitions offered on the "Buscar jogos" screen. Keys are ESPN league
    | slugs; any other slug also works when importing by link.
    */
    'leagues' => [
        'bra.1' => 'Brasileirão Série A',
        'bra.2' => 'Brasileirão Série B',
        'bra.copa_do_brazil' => 'Copa do Brasil',
        'conmebol.libertadores' => 'Libertadores',
        'conmebol.sudamericana' => 'Sul-Americana',
        'bra.camp.paulista' => 'Paulistão',
        'bra.camp.carioca' => 'Carioca',
        'bra.camp.mineiro' => 'Mineiro',
        'bra.camp.gaucho' => 'Gauchão',
        'uefa.champions' => 'Champions League',
        'uefa.europa' => 'Europa League',
        'eng.1' => 'Premier League',
        'esp.1' => 'La Liga',
        'ita.1' => 'Serie A (Itália)',
        'ger.1' => 'Bundesliga',
        'fra.1' => 'Ligue 1',
        'por.1' => 'Primeira Liga (Portugal)',
        'arg.1' => 'Liga Profissional (Argentina)',
        'fifa.world' => 'Copa do Mundo',
        'fifa.cwc' => 'Mundial de Clubes',
    ],

];
