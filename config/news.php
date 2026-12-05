<?php

/*
| Football news: headlines from public RSS feeds, shown on the home page and
| on /noticias. Headlines only link to the source; nothing is copied.
*/

$crest = fn (int $espnId) => "https://a.espncdn.com/i/teamlogos/soccer/500/{$espnId}.png";
$ge = fn (string $path) => "https://ge.globo.com/rss/ge/{$path}/";

return [

    // Feeds are read again every few minutes, after a page view.
    'refresh_seconds' => (int) env('NEWS_REFRESH_SECONDS', 600),
    'max_age_days' => 7,
    'keep' => 600,
    'per_page' => 18,

    // Football in general. `timezone` reads the feed's dates in that zone,
    // whatever zone they claim (ESPN labels Brasília time as EST).
    'feeds' => [
        ['name' => 'ge', 'url' => $ge('futebol')],
        ['name' => 'ge', 'url' => $ge('futebol/brasileirao-serie-a')],
        ['name' => 'ESPN', 'url' => 'https://www.espn.com.br/rss/futebol', 'timezone' => 'America/Sao_Paulo'],
        ['name' => 'Google Notícias', 'url' => 'https://news.google.com/rss/search?hl=pt-BR&gl=BR&ceid=BR:pt-419&q=futebol+when:2d'],
    ],

    /*
    | The Série A clubs offered as filters on /noticias, in this order. Each
    | club's own feed brings its news; a headline from any feed also counts
    | for every club whose `terms` it names (whole words, accents ignored,
    | lower case). Leave out words with a second meaning ("vitória", "coxa",
    | "inter" of Milan). Update the list when the season's clubs change.
    */
    'clubs' => [
        ['slug' => 'athletico-pr', 'name' => 'Athletico-PR', 'crest' => $crest(3458), 'feed' => $ge('pr/futebol/times/athletico-pr'), 'terms' => ['athletico', 'athletico-pr', 'furacao']],
        ['slug' => 'atletico-mg', 'name' => 'Atlético-MG', 'crest' => $crest(7632), 'feed' => $ge('futebol/times/atletico-mg'), 'terms' => ['atletico-mg', 'atletico mineiro', 'galo']],
        ['slug' => 'bahia', 'name' => 'Bahia', 'crest' => $crest(9967), 'feed' => $ge('ba/futebol/times/bahia'), 'terms' => ['bahia', 'esquadrao']],
        ['slug' => 'botafogo', 'name' => 'Botafogo', 'crest' => $crest(6086), 'feed' => $ge('futebol/times/botafogo'), 'terms' => ['botafogo', 'fogao', 'glorioso']],
        ['slug' => 'bragantino', 'name' => 'Bragantino', 'crest' => $crest(6079), 'feed' => $ge('sp/vale-do-paraiba-regiao/futebol/times/bragantino'), 'terms' => ['bragantino', 'massa bruta']],
        ['slug' => 'chapecoense', 'name' => 'Chapecoense', 'crest' => $crest(9318), 'feed' => $ge('sc/futebol/times/chapecoense'), 'terms' => ['chapecoense', 'chape']],
        ['slug' => 'corinthians', 'name' => 'Corinthians', 'crest' => $crest(874), 'feed' => $ge('futebol/times/corinthians'), 'terms' => ['corinthians', 'timao']],
        ['slug' => 'coritiba', 'name' => 'Coritiba', 'crest' => $crest(3456), 'feed' => $ge('pr/futebol/times/coritiba'), 'terms' => ['coritiba', 'coxa-branca']],
        ['slug' => 'cruzeiro', 'name' => 'Cruzeiro', 'crest' => $crest(2022), 'feed' => $ge('futebol/times/cruzeiro'), 'terms' => ['cruzeiro', 'raposa']],
        ['slug' => 'flamengo', 'name' => 'Flamengo', 'crest' => $crest(819), 'feed' => $ge('futebol/times/flamengo'), 'terms' => ['flamengo', 'mengao', 'fla']],
        ['slug' => 'fluminense', 'name' => 'Fluminense', 'crest' => $crest(3445), 'feed' => $ge('futebol/times/fluminense'), 'terms' => ['fluminense', 'flu']],
        ['slug' => 'gremio', 'name' => 'Grêmio', 'crest' => $crest(6273), 'feed' => $ge('rs/futebol/times/gremio'), 'terms' => ['gremio', 'gremista', 'imortal']],
        ['slug' => 'internacional', 'name' => 'Internacional', 'crest' => $crest(1936), 'feed' => $ge('rs/futebol/times/internacional'), 'terms' => ['internacional', 'colorado', 'colorados']],
        ['slug' => 'mirassol', 'name' => 'Mirassol', 'crest' => $crest(9169), 'feed' => $ge('sp/rio-preto-e-regiao/futebol/times/mirassol'), 'terms' => ['mirassol']],
        ['slug' => 'palmeiras', 'name' => 'Palmeiras', 'crest' => $crest(2029), 'feed' => $ge('futebol/times/palmeiras'), 'terms' => ['palmeiras', 'verdao']],
        ['slug' => 'remo', 'name' => 'Remo', 'crest' => $crest(4936), 'feed' => $ge('pa/futebol/times/remo'), 'terms' => ['remo', 'leao azul']],
        ['slug' => 'santos', 'name' => 'Santos', 'crest' => $crest(2674), 'feed' => $ge('sp/santos-e-regiao/futebol/times/santos'), 'terms' => ['santos', 'peixe']],
        ['slug' => 'sao-paulo', 'name' => 'São Paulo', 'crest' => $crest(2026), 'feed' => $ge('futebol/times/sao-paulo'), 'terms' => ['sao paulo', 'sao-paulo', 'spfc']],
        ['slug' => 'vasco', 'name' => 'Vasco', 'crest' => $crest(3454), 'feed' => $ge('futebol/times/vasco'), 'terms' => ['vasco', 'gigante da colina']],
        ['slug' => 'vitoria', 'name' => 'Vitória', 'crest' => $crest(3457), 'feed' => $ge('ba/futebol/times/vitoria'), 'terms' => ['vitoria-ba', 'leao da barra']],
    ],

];
