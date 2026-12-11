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
            // site.web.api is the host espn.com itself calls. ESPN's CDN refuses
            // site.api to many hosting providers' servers, but not this one.
            'base_url' => env('FEEDS_ESPN_BASE_URL', 'https://site.web.api.espn.com/apis/site/v2/sports/soccer'),
        ],
        'ge' => ['label' => 'ge'],
        'uol' => ['label' => 'UOL'],
        'terra' => ['label' => 'Terra'],
    ],

    /*
    | Competitions offered on the "Buscar jogos" screen. Keys are ESPN league
    | slugs; any other slug also works when importing by link.
    */
    /*
    | League tables ("Classificação" on the match page). The table is cached
    | for `ttl` seconds; while one of its matches is live, the live scores are
    | applied on top of it and refreshed every `live_ttl` seconds.
    */
    'standings' => [
        'base_url' => env('FEEDS_ESPN_STANDINGS_URL', 'https://site.web.api.espn.com/apis/v2/sports/soccer'),
        'ttl' => 300,
        'live_ttl' => 45,

        // Zones for leagues whose table comes without them: [from, to, label, colour].
        'zones' => [
            'bra.1' => [[17, 20, 'Rebaixamento', '#ef4444']],
            'bra.2' => [[1, 4, 'Acesso à Série A', '#22c55e'], [17, 20, 'Rebaixamento', '#ef4444']],
        ],

        // Matches imported from ge, UOL or Terra, or created by hand, find their
        // table by competition name (compared without accents or case).
        'aliases' => [
            'bra.1' => ['brasileirao', 'brasileirao serie a', 'campeonato brasileiro', 'campeonato brasileiro serie a', 'serie a'],
            'bra.2' => ['brasileirao serie b', 'campeonato brasileiro serie b', 'serie b'],
            'conmebol.libertadores' => ['libertadores', 'copa libertadores', 'conmebol libertadores'],
            'conmebol.sudamericana' => ['sul americana', 'copa sul americana', 'sudamericana'],
            'eng.1' => ['premier league', 'campeonato ingles'],
            'esp.1' => ['la liga', 'laliga', 'campeonato espanhol'],
            'ita.1' => ['serie a italia', 'campeonato italiano'],
            'ger.1' => ['bundesliga', 'campeonato alemao'],
            'fra.1' => ['ligue 1', 'campeonato frances'],
            'por.1' => ['primeira liga', 'liga portugal', 'campeonato portugues'],
            'uefa.champions' => ['champions league', 'liga dos campeoes'],
        ],
    ],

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
        'fifa.worldq.conmebol' => 'Eliminatórias Sul-Americanas',
        'conmebol.america' => 'Copa América',
        'fifa.friendly' => 'Amistosos de seleções',
        'fifa.cwc' => 'Mundial de Clubes',
        'fifa.intercontinental_cup' => 'Copa Intercontinental',
    ],

    /*
    | Automatic import: the master picks competitions in the panel and the
    | site imports their matches by itself, with automatic narration on.
    | `groups` is how they are offered; `teams` are one team's matches in
    | several competitions (the Brazil national team in friendlies,
    | qualifiers, Copa América and the World Cup).
    */
    'auto_import' => [
        'groups' => [
            'Brasil' => ['bra.1', 'bra.2', 'bra.copa_do_brazil', 'conmebol.libertadores', 'conmebol.sudamericana', 'bra.camp.paulista', 'bra.camp.carioca', 'bra.camp.mineiro', 'bra.camp.gaucho'],
            'Europa' => ['uefa.champions', 'uefa.europa', 'eng.1', 'esp.1', 'ita.1', 'ger.1', 'fra.1', 'por.1'],
            'Seleções' => ['selecao', 'fifa.world', 'conmebol.america', 'fifa.worldq.conmebol'],
            'Outros' => ['arg.1', 'fifa.cwc', 'fifa.intercontinental_cup'],
        ],

        'teams' => [
            'selecao' => [
                'label' => 'Seleção Brasileira (todos os jogos)',
                'team' => '205',
                'leagues' => ['fifa.friendly', 'fifa.worldq.conmebol', 'conmebol.america', 'fifa.world'],
            ],
        ],

        // Checked when the master first opens the screen.
        'defaults' => ['bra.1', 'bra.2', 'bra.copa_do_brazil', 'conmebol.libertadores', 'conmebol.sudamericana', 'uefa.champions', 'eng.1', 'esp.1', 'ita.1', 'ger.1', 'fra.1', 'selecao'],

        // How far ahead to look: 0 = today only, 1 = today and tomorrow...
        'days' => [0 => 'Só os jogos de hoje', 1 => 'Hoje e amanhã', 2 => 'Hoje e os próximos 2 dias'],

        // A search every `every_minutes`, driven by the site's traffic like the
        // match queue: at most `max` imports or `seconds` per turn; the rest
        // come in on the next turns. Fixture lists are cached for `listing_ttl`.
        'every_minutes' => (int) env('AUTO_IMPORT_EVERY', 15),
        'max' => (int) env('AUTO_IMPORT_MAX', 3),
        'seconds' => (int) env('AUTO_IMPORT_SECONDS', 40),
        'listing_ttl' => 1200,

        // A match that fails to import is tried again later, this many times in all.
        'attempts' => 3,
    ],

];
