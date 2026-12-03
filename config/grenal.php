<?php

/*
| /grenal: special page about Grêmio and Inter after the last round of the
| 2026 Brasileirão (Grêmio stayed up, Inter went down), from the Grêmio side.
*/

return [

    'clubs' => [
        'gremio' => ['names' => ['Grêmio', 'Gremio']],
        'inter' => ['names' => ['Internacional', 'Inter']],
    ],

    // End of the match that sent Inter down (Cruzeiro 3 x 2 Internacional).
    'relegated_at' => '2026-12-02T23:30:00-03:00',

    // News and videos are read again every few minutes, after a page view.
    'refresh_seconds' => 600,
    'max_age_days' => 5,
    'videos_per_channel' => 4,

    // RSS/Atom feeds. `club` is used when a headline names neither club;
    // a "neutral" source only brings what names one. Google News answers
    // 429 to many quick requests, so keep its feeds few.
    'news' => [
        ['name' => 'ge RS', 'url' => 'https://ge.globo.com/rss/ge/rs/futebol/times/gremio/', 'club' => 'gremio'],
        ['name' => 'ge RS', 'url' => 'https://ge.globo.com/rss/ge/rs/futebol/times/internacional/', 'club' => 'inter'],
        ['name' => 'Rádio Guaíba', 'url' => 'https://guaiba.com.br/esporte/feed/', 'club' => 'neutral'],
        ['name' => 'Rádio Grenal', 'url' => 'https://www.radiogrenal.com.br/feed/', 'club' => 'neutral'],
        // Google News: GZH, Correio do Povo, ESPN and others, which have no feed of their own.
        ['name' => 'Google Notícias', 'url' => 'https://news.google.com/rss/search?hl=pt-BR&gl=BR&ceid=BR:pt-419&q=Gr%C3%AAmio+when:3d', 'club' => 'gremio'],
        ['name' => 'Google Notícias', 'url' => 'https://news.google.com/rss/search?hl=pt-BR&gl=BR&ceid=BR:pt-419&q=Gr%C3%AAmio+site:gauchazh.clicrbs.com.br+when:3d', 'club' => 'gremio'],
        ['name' => 'Google Notícias', 'url' => 'https://news.google.com/rss/search?hl=pt-BR&gl=BR&ceid=BR:pt-419&q=Internacional+rebaixado+when:3d', 'club' => 'inter'],
        ['name' => 'Google Notícias', 'url' => 'https://news.google.com/rss/search?hl=pt-BR&gl=BR&ceid=BR:pt-419&q=Inter+site:gauchazh.clicrbs.com.br+when:3d', 'club' => 'inter'],
        ['name' => 'Google Notícias', 'url' => 'https://news.google.com/rss/search?hl=pt-BR&gl=BR&ceid=BR:pt-419&q=Grenal+when:3d', 'club' => 'both'],
    ],

    // YouTube channels, read from their public feeds (no API key).
    'youtube' => [
        // The clubs.
        ['name' => 'Grêmio FBPA', 'id' => 'UCHKbUAiKHsWCCZrkDY_PZ8Q', 'club' => 'gremio'],
        ['name' => 'Sport Club Internacional', 'id' => 'UC7hAvFDWwVajRqrI86KCoxA', 'club' => 'inter'],
        // Radio and TV from Porto Alegre: only videos that name the clubs.
        ['name' => 'Gaúcha', 'id' => 'UCRC3upGcj_decdPi7JXT7Bg', 'club' => 'neutral'],
        ['name' => 'Gaúcha Esportes', 'id' => 'UCVuih8U_4y1E8ecZZoZw_hw', 'club' => 'neutral'],
        ['name' => 'GZH', 'id' => 'UCUE2SZQrlscY_rMphL6G5aQ', 'club' => 'neutral'],
        ['name' => 'Rádio Guaíba', 'id' => 'UCcrwxZP-L12EFr150HTFk3w', 'club' => 'neutral'],
        ['name' => 'Guaíba Esporte', 'id' => 'UCxJUykRsDm0bUJGopl-Xf3A', 'club' => 'neutral'],
        ['name' => 'Rádio Grenal', 'id' => 'UCuMeXd0SKadgPqE9gCuodCA', 'club' => 'neutral'],
        ['name' => 'Band RS', 'id' => 'UC8PdrO-xSiQm7L_PJpDqbrA', 'club' => 'neutral'],
        ['name' => 'Esporte Band RS', 'id' => 'UCrmnzU5nF4-DBtTx114r_hw', 'club' => 'neutral'],
        ['name' => 'Os Donos da Bola RS', 'id' => 'UCVbDpY3kBlDM1loKSZaDjzA', 'club' => 'neutral'],
        ['name' => 'Canal do Gabardo', 'id' => 'UCTdrwFad0HRoBq58P91nX1w', 'club' => 'neutral'],
        // Grêmio fans and journalists.
        ['name' => 'Rádio Imortal', 'id' => 'UCuyZWVsf1xfHMP9TFiC2x8g', 'club' => 'gremio'],
        ['name' => 'Canal do CCD', 'id' => 'UC-vcAXksTA21wp1iN4ZGv6Q', 'club' => 'gremio'],
        ['name' => 'Careca de Saber TV', 'id' => 'UCUaNjDcaVliZyWd-MgsDAzw', 'club' => 'gremio'],
        ['name' => 'FBI Tricolor', 'id' => 'UC460KpIouxNkg2PTB7qp01A', 'club' => 'gremio'],
        ['name' => 'Hora de Grêmio', 'id' => 'UCP3Las447HpyS0Zv25M2Ctw', 'club' => 'gremio'],
        // And the other side, for the record.
        ['name' => 'Canal do Vaguinha', 'id' => 'UCkoqa3e5oFNkEGvgrxLAmrQ', 'club' => 'inter'],
        ['name' => 'Alexandre Ernst', 'id' => 'UCBgSy_cNIoGYnyLjmKHQOAg', 'club' => 'inter'],
        ['name' => 'Cancha Colorada', 'id' => 'UCVL8pQFy-rJP9ZbkMN8pU-g', 'club' => 'inter'],
    ],

    'radios' => [
        ['name' => 'Rádio Grenal', 'frequency' => 'FM 95,9', 'url' => 'https://www.radiogrenal.com.br/', 'note' => 'A dupla 24 horas'],
        ['name' => 'Rádio Gaúcha', 'frequency' => 'AM 600 · FM 93,7', 'url' => 'https://gauchazh.clicrbs.com.br/gaucha/', 'note' => 'Sala de Redação às 13h'],
        ['name' => 'Rádio Guaíba', 'frequency' => 'FM 101,3', 'url' => 'https://guaiba.com.br/ouca-ao-vivo/', 'note' => null],
        ['name' => 'Rádio Pampa', 'frequency' => 'AM 970', 'url' => 'https://www.radiopampa.com.br/', 'note' => null],
    ],

    // Weekly shows that talk football. days: 1 = Monday ... 7 = Sunday,
    // times in Brasília. `date` limits a one-off show to that day. Checked on
    // 2026-12-03 against the stations' own grids (RBS TV, Gaúcha, Guaíba,
    // Rádio Grenal, Itatiaia) and meuguia.tv / guiadetv.com for the rest.
    'programs' => [
        // Thursday 2026-12-03, the day after the last round: the Brasileirão awards.
        ['name' => 'Bola de Prata (ao vivo)', 'channel' => 'ESPN', 'kind' => 'tv_fechada', 'region' => 'nacional', 'start' => '12:00', 'end' => '14:00', 'url' => 'https://www.espn.com.br/', 'days' => [4], 'note' => 'Prêmio do Brasileirão; reprise às 18h na ESPN 2', 'date' => '2026-12-03'],
        ['name' => 'Prêmio do Brasileirão (ao vivo)', 'channel' => 'SporTV e GE TV', 'kind' => 'tv_fechada', 'region' => 'nacional', 'start' => '20:00', 'end' => '22:00', 'url' => 'https://ge.globo.com/sportv/', 'days' => [4], 'note' => 'Reprise às 23h35 no SporTV', 'date' => '2026-12-03'],

        // Rio Grande do Sul.
        ['name' => 'Café com Futebol', 'channel' => 'Rádio Grenal', 'kind' => 'radio', 'region' => 'RS', 'start' => '06:00', 'end' => '08:00', 'url' => 'https://www.radiogrenal.com.br/', 'days' => [1, 2, 3, 4, 5]],
        ['name' => 'Gaúcha Atualidade', 'channel' => 'Rádio Gaúcha', 'kind' => 'radio', 'region' => 'RS', 'start' => '08:10', 'end' => '10:00', 'url' => 'https://gauchazh.clicrbs.com.br/gaucha/', 'days' => [1, 2, 3, 4, 5], 'note' => 'Jornalismo; hoje a pauta é a dupla'],
        ['name' => 'Futebol Alegria do Povo', 'channel' => 'Rádio Grenal', 'kind' => 'radio', 'region' => 'RS', 'start' => '08:00', 'end' => '11:00', 'url' => 'https://www.radiogrenal.com.br/', 'days' => [1, 2, 3, 4, 5]],
        ['name' => 'Dupla em Debate', 'channel' => 'Rádio Grenal', 'kind' => 'radio', 'region' => 'RS', 'start' => '11:00', 'end' => '15:00', 'url' => 'https://www.radiogrenal.com.br/', 'days' => [1, 2, 3, 4, 5], 'note' => 'Com a Prorrogação das 13h às 15h'],
        ['name' => 'Esportes ao Meio-Dia', 'channel' => 'Rádio Gaúcha', 'kind' => 'radio', 'region' => 'RS', 'start' => '12:00', 'end' => '12:50', 'url' => 'https://gauchazh.clicrbs.com.br/gaucha/', 'days' => [1, 2, 3, 4, 5]],
        ['name' => 'Globo Esporte RS', 'channel' => 'RBS TV', 'kind' => 'tv_rs', 'region' => 'RS', 'start' => '13:00', 'end' => '13:25', 'url' => 'https://globoplay.globo.com/', 'days' => [1, 2, 3, 4, 5, 6]],
        ['name' => 'Sala de Redação', 'channel' => 'Rádio Gaúcha', 'kind' => 'radio', 'region' => 'RS', 'start' => '13:00', 'end' => '15:00', 'url' => 'https://gauchazh.clicrbs.com.br/gaucha/', 'days' => [1, 2, 3, 4, 5], 'note' => 'Também ao vivo no YouTube da GZH'],
        ['name' => 'Grenal FC', 'channel' => 'Rádio Grenal', 'kind' => 'radio', 'region' => 'RS', 'start' => '15:00', 'end' => '19:00', 'url' => 'https://www.radiogrenal.com.br/', 'days' => [1, 2, 3, 4, 5]],
        ['name' => 'Repórter Esportivo', 'channel' => 'Rádio Guaíba', 'kind' => 'radio', 'region' => 'RS', 'start' => '17:00', 'end' => '18:50', 'url' => 'https://guaiba.com.br/ouca-ao-vivo/', 'days' => [1, 2, 3, 4, 5]],
        ['name' => 'Hoje nos Esportes', 'channel' => 'Rádio Gaúcha', 'kind' => 'radio', 'region' => 'RS', 'start' => '17:30', 'end' => '18:50', 'url' => 'https://gauchazh.clicrbs.com.br/gaucha/', 'days' => [1, 2, 3, 4, 5]],
        ['name' => 'Guaíba Esportes', 'channel' => 'Rádio Guaíba', 'kind' => 'radio', 'region' => 'RS', 'start' => '19:00', 'end' => '21:00', 'url' => 'https://guaiba.com.br/ouca-ao-vivo/', 'days' => [1, 2, 3, 4, 5]],
        ['name' => 'Clube Grenal', 'channel' => 'Rádio Grenal', 'kind' => 'radio', 'region' => 'RS', 'start' => '19:00', 'end' => '22:00', 'url' => 'https://www.radiogrenal.com.br/', 'days' => [1, 2, 3, 4, 5]],
        ['name' => 'Show dos Esportes', 'channel' => 'Rádio Gaúcha', 'kind' => 'radio', 'region' => 'RS', 'start' => '20:00', 'end' => '22:00', 'url' => 'https://gauchazh.clicrbs.com.br/gaucha/', 'days' => [1, 2, 3, 4, 5]],
        ['name' => 'Grenal Show', 'channel' => 'Rádio Grenal', 'kind' => 'radio', 'region' => 'RS', 'start' => '22:00', 'end' => '01:00', 'url' => 'https://www.radiogrenal.com.br/', 'days' => [1, 2, 3, 4, 5]],

        // National TV (São Paulo/Rio feeds of the open channels).
        ['name' => 'Jogo Aberto', 'channel' => 'Band', 'kind' => 'tv_aberta', 'region' => 'nacional', 'start' => '11:00', 'end' => '12:00', 'url' => 'https://www.band.com.br/esportes/jogo-aberto', 'days' => [1, 2, 3, 4, 5]],
        ['name' => 'Jogo Aberto: Debate', 'channel' => 'Band', 'kind' => 'tv_aberta', 'region' => 'nacional', 'start' => '12:00', 'end' => '13:00', 'url' => 'https://www.band.com.br/esportes/jogo-aberto', 'days' => [1, 2, 3, 4, 5]],
        ['name' => 'Bola na Rede', 'channel' => 'RedeTV!', 'kind' => 'tv_aberta', 'region' => 'nacional', 'start' => '12:00', 'end' => '13:00', 'url' => 'https://www.redetv.uol.com.br/', 'days' => [1, 2, 3, 4, 5]],
        ['name' => 'Globo Esporte', 'channel' => 'Globo', 'kind' => 'tv_aberta', 'region' => 'nacional', 'start' => '13:00', 'end' => '13:25', 'url' => 'https://globoplay.globo.com/', 'days' => [1, 2, 3, 4, 5, 6], 'note' => 'Cada estado tem a sua edição'],
        ['name' => 'Os Donos da Bola', 'channel' => 'Band', 'kind' => 'tv_aberta', 'region' => 'nacional', 'start' => '13:00', 'end' => '14:30', 'url' => 'https://www.band.com.br/esportes/os-donos-da-bola', 'days' => [1, 2, 3, 4, 5]],

        // Pay TV.
        ['name' => 'sportv News', 'channel' => 'SporTV', 'kind' => 'tv_fechada', 'region' => 'nacional', 'start' => '08:30', 'end' => '10:00', 'url' => 'https://ge.globo.com/sportv/', 'days' => [1, 2, 3, 4, 5]],
        ['name' => 'Redação sportv', 'channel' => 'SporTV', 'kind' => 'tv_fechada', 'region' => 'nacional', 'start' => '10:00', 'end' => '12:15', 'url' => 'https://ge.globo.com/sportv/', 'days' => [1, 2, 3, 4, 5]],
        ['name' => 'SportsCenter', 'channel' => 'ESPN', 'kind' => 'tv_fechada', 'region' => 'nacional', 'start' => '10:00', 'end' => '12:00', 'url' => 'https://www.espn.com.br/', 'days' => [1, 2, 3, 4, 5], 'note' => 'Outras edições às 21h e às 23h'],
        ['name' => 'G4', 'channel' => 'BandSports', 'kind' => 'tv_fechada', 'region' => 'nacional', 'start' => '12:00', 'end' => '14:15', 'url' => 'https://www.band.com.br/bandsports', 'days' => [1, 2, 3, 4, 5]],
        ['name' => 'Tá On', 'channel' => 'SporTV', 'kind' => 'tv_fechada', 'region' => 'nacional', 'start' => '12:15', 'end' => '13:00', 'url' => 'https://ge.globo.com/sportv/', 'days' => [1, 2, 3, 4, 5]],
        ['name' => 'Seleção sportv', 'channel' => 'SporTV', 'kind' => 'tv_fechada', 'region' => 'nacional', 'start' => '13:00', 'end' => '15:30', 'url' => 'https://ge.globo.com/sportv/', 'days' => [1, 2, 3, 4, 5]],
        ['name' => 'F Show', 'channel' => 'ESPN', 'kind' => 'tv_fechada', 'region' => 'nacional', 'start' => '14:00', 'end' => '15:30', 'url' => 'https://www.espn.com.br/', 'days' => [1, 2, 3, 4, 5]],
        ['name' => 'Mundo F', 'channel' => 'ESPN', 'kind' => 'tv_fechada', 'region' => 'nacional', 'start' => '15:30', 'end' => '16:50', 'url' => 'https://www.espn.com.br/', 'days' => [1, 2, 3, 4, 5]],
        ['name' => 'Resenha Rádio Bandeirantes', 'channel' => 'BandSports', 'kind' => 'tv_fechada', 'region' => 'nacional', 'start' => '17:00', 'end' => '18:00', 'url' => 'https://www.band.com.br/bandsports', 'days' => [1, 2, 3, 4, 5]],
        ['name' => 'Tá na Área', 'channel' => 'SporTV', 'kind' => 'tv_fechada', 'region' => 'nacional', 'start' => '18:00', 'end' => '20:00', 'url' => 'https://ge.globo.com/sportv/', 'days' => [1, 2, 3, 4, 5], 'note' => 'O horário muda conforme o dia'],
        ['name' => 'Bola Rolando', 'channel' => 'BandSports', 'kind' => 'tv_fechada', 'region' => 'nacional', 'start' => '18:00', 'end' => '19:20', 'url' => 'https://www.band.com.br/bandsports', 'days' => [1, 2, 3, 4, 5]],
        ['name' => 'Central Xsports', 'channel' => 'Xsports', 'kind' => 'tv_fechada', 'region' => 'nacional', 'start' => '18:45', 'end' => '19:45', 'url' => 'https://www.xsports.com.br/', 'days' => [4], 'date' => '2026-12-03'],
        ['name' => 'Equipe F', 'channel' => 'ESPN', 'kind' => 'tv_fechada', 'region' => 'nacional', 'start' => '19:00', 'end' => '21:00', 'url' => 'https://www.espn.com.br/', 'days' => [1, 2, 3, 4, 5]],
        ['name' => 'Troca de Passes', 'channel' => 'SporTV', 'kind' => 'tv_fechada', 'region' => 'nacional', 'start' => '22:00', 'end' => '23:30', 'url' => 'https://ge.globo.com/sportv/', 'days' => [1, 2, 3, 4, 5]],

        // National radio.
        ['name' => 'Rádio Esportes', 'channel' => 'Rádio Itatiaia', 'kind' => 'radio', 'region' => 'nacional', 'start' => '11:30', 'end' => '13:00', 'url' => 'https://www.itatiaia.com.br/', 'days' => [1, 2, 3, 4, 5], 'note' => 'Foco nos clubes mineiros'],
        ['name' => 'Turma do Bate Bola', 'channel' => 'Rádio Itatiaia', 'kind' => 'radio', 'region' => 'nacional', 'start' => '18:00', 'end' => '20:00', 'url' => 'https://www.itatiaia.com.br/', 'days' => [1, 2, 3, 4, 5, 6]],
    ],

];
