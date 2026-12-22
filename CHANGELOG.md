# Changelog

All notable changes to this project are documented here. The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and the project uses [Semantic Versioning](https://semver.org/).

Each entry starts with a short **bold title**: the "What's new" section of the README lists those titles for the latest versions. New work goes under "Unreleased"; `php artisan release <version>` turns it into a version (see "Releasing" in CONTRIBUTING.md).

## [Unreleased]

## [1.7.0] - 2026-12-22

### Added

- **FIFA Intercontinental Cup** matches are available in the match search and automatic import screens.

### Fixed

- **Failed source lookups are reported**: when a source could not be read for some championships, **Buscar agora** on the automatic import screen showed only the match counts, in red, without saying why. The message now says how many lookups failed.
- **`composer setup` works on a fresh clone**: it stopped at the first step with "Database file does not exist", because the application opens the SQLite database while Composer finishes. The file is now created first.
- **League tables keep the official order**: teams level on points were sorted again by goal difference even when they were not playing, so leagues with other tie-breaks, such as La Liga and Serie A, showed them in the wrong places with false "subiu" and "caiu" arrows. Teams that are not playing now keep the official order among themselves.

### Security

- **Dependencies updated**: Laravel, Symfony, Guzzle, CommonMark, Carbon, Fortify and the passkey libraries were moved to versions without known vulnerabilities (`composer audit` reported advisories in 15 packages).

## [1.6.0] - 2026-12-05

### Added

- **Search and pages in the panel**: the lists of matches, teams, users, channels and a channel's matches show 20 to 30 at a time, with page links and a search box that ignores accents and case ("gremio" finds Grêmio). Matches are split into "Próximos e ao vivo" (live first, then the next kickoffs) and "Encerrados" (newest first), each with its count.

## [1.5.0] - 2026-12-05

### Added

- **Menu at the top**: Jogos, Notícias and Contato in the header of the main site's pages, in a row of their own under the logo on phones. Channel pages keep their own header.

## [1.4.0] - 2026-12-05

### Added

- **Football news**: the home page shows the latest headlines of Brazilian and world football, read from public feeds (ge, ESPN, Google Notícias and one ge feed per Série A club), with a link to `/noticias`. There, the crests of the 20 Série A clubs filter the headlines by club, a page at a time. Headlines only link to the source.
- **Contact form** at the bottom of the home page: name, e-mail and message, mailed to the address in `CONTACT_EMAIL` with the sender as reply-to. Limited to 5 messages per 10 minutes, with a hidden field that stops bots.

### Changed

- **Dependencies up to date**: PHPUnit 13, VueUse 15, vue-input-otp 0.4 and the Rollup binaries. TypeScript 7 and the Node.js 26 types wait: the type check doesn't run on TypeScript 7 yet, and the project runs on Node.js 22.

### Fixed

- **A source's score survives typed lances**: on a match with automatic narration, every lance typed in the panel recounted the score from the goal lances. With the feed keeping the score but not the lances, a typed comment or card set the scoreboard to 0–0 until the next update. Only adding, editing or deleting a goal recounts now.
- **A typed minute puts the lance in its half**: a goal logged at the interval or after the final whistle with its minute typed was stored as an interval or post-match lance, so the page showed "Int" in place of the minute or put the goal above the final whistle. It now goes to the half the minute belongs to, also when the minute or its stoppage time is corrected later, and link previews list a goal logged after the whistle last.
- **Schedulers no longer land on a 403**: creating, editing or importing a match with `manage_games` but without `narrate` sent the account to the live screen, which it can't open. It goes back to the match list, and the search list shows "Já importado" without the link to narrate.
- **Match clock on time**: the shared copies of the match page and of the games lists carried the time they were made, so the clock on the public pages could run up to 30 seconds late.
- **Phone layouts**: the narration screen was cut off on the right on screens narrower than 380 px (the stats card was wider than the screen), a long competition name made the home page scroll sideways, and long team names or a long word in a lance did the same to the teams list, the lineup editor and the match page.
- **Live updates in local development**: `.env.example` left the Reverb credentials empty, so after `composer setup` Reverb refused every connection and broadcast, and the pages fell back to reloading every 15 seconds. It now carries the demo credentials Docker uses.

## [1.3.0] - 2026-12-03

### Added

- **Error pages in the site's look**: 404, 403, 419, 429, 500, 503 and the rest, in Portuguese, standing alone so they show even when the app is broken.
- **Account e-mails with the site's identity**: logo and colors, the person's name, the channel's name, how long the link lasts, and a footer with the site's address.
- **Especial Grenal** at `/grenal`: the last round of Grêmio (stayed up) and Inter (relegated), from the Grêmio side, with the matches and goals, the bottom of the table, a satire section, news headlines and YouTube videos from public feeds of the clubs, Porto Alegre radios and fans, today's schedule of football shows on TV, radio and YouTube, and the radios to listen live.
- **Importação automática** for the site master: tick competitions (Brazilian, main European leagues, national teams, with a **Seleção Brasileira** option that follows Brazil in every competition) and the site imports their matches for today and the next days by itself, with automatic narration on. A few matches per turn, each one only once; deleted matches don't come back. **Buscar agora** searches right away.
- **More competitions on "Buscar jogos"**: Eliminatórias Sul-Americanas, Copa América and international friendlies.

### Fixed

- **Importing during the automatic import**: importing a match from the search list while the automatic import was saving its own matches failed with "Não foi possível importar esse jogo agora" (the database refused a second writer). Transactions now wait for their turn to write, an import no longer holds the database while it downloads squads or crests, and if the database is still busy the search list says so.
- **No technical errors on screen**: errors never reach people as Laravel's page in a pop-up or as a database message. A form goes back with a plain message, a page that can't be shown opens the site's error page, a background refresh fails quietly. Requests made by votes, alerts and imports say what went wrong (no connection, page open too long, too many tries).
- **Odd input answered with a message**: the search list's address filters, the sign-in rate limit, the password change and the channel sign-up all answered 500 to a field sent as a list.

## [1.2.0] - 2026-12-02

### Added

- **Channels**: public sign-ups on the hosted domain (`meu.lanceaovivo.com.br/slug`). Each channel has its own teams, games, narration and team of narrators, with the same features as the main site, separate logins and limits per channel. The main site's master can open any channel under **Canais** to edit or delete its accounts, teams and games, and suspend or delete the channel.
- **Caching for heavy traffic**: match pages, fan poll counts and games lists are shared between visitors for a few seconds and refreshed as soon as the narrator saves; SQLite runs in WAL mode; long browser caching for built assets, crests and icons; the unused WebSocket path no longer starts PHP. See "Running under heavy traffic" in the README.
- **One address for the site**: in production, old addresses and `www` redirect to `APP_URL` keeping the path, and HTTP redirects to HTTPS.
- **Terra as a source** for automatic narration: paste a match's "ao vivo" link (`terra.com.br/…/ao-vivo/…/12345/`) to import it and keep it in sync. Score, period, goals, cards, subs and the minute-by-minute narration come from the page; lineups, stats, venue and referee from the data Terra loads with it, when the page names the match there.
- **Import several matches at once**: "Importar" on the search list imports in the background, several at a time, one after the other ("Na fila"); each button turns into "Já importado: narrar".
- **Analytics** page for the site master: people online now and on which page, today's peak, views per hour and visitors per day, top pages, traffic sources and devices, and per match the audience, poll split, man-of-the-match ranking, reactions and goal alerts. Refreshed at most once a minute; robots, link previews and logged-in users are not counted, and visitors are stored only as an anonymous hash.
- **Match updates without a per-minute cron**: updates run through a queue, one match at a time, and the site's traffic gives it a short turn every few seconds (after the response is sent), so feeds keep moving when the host's cron runs only every 15 to 30 minutes.

### Fixed

- **ESPN from hosting servers**: ESPN is called through `site.web.api.espn.com`, which shared hosting servers can reach.
- **Repeated player in a source's lineup**: a match whose source listed the same player twice failed every update with a database error (no score, no lances). Each player now counts once, a lineup that can't be saved no longer blocks the rest of the update, and the narrator sees a plain message instead of the database error.

## [1.1.0] - 2026-12-01

### Added

- **Automatic narration**: "Buscar jogos online" lists fixtures from ESPN by competition and day and imports a match with teams, squads and crests. A scheduled `feeds:sync` keeps the score, clock, key events, play-by-play, lineups and stats up to date every 1 or 2 minutes. Matches can also follow a pasted ESPN, ge or UOL link, and the narrator's own lances, edits and deletions are kept. Imported teams keep a stored copy of the source's crest, so shared links show the real crest; `php artisan feeds:crests` does the same for teams imported earlier.
- **Crowd features** on the public match page: a "Quem vence?" poll, a "Craque do jogo" vote from the second half on and emoji reactions under each lance, counted live over Reverb. The narrator follows the numbers in a new **Torcida** card and can switch them off per match.
- **Goal alerts** with Web Push: "Avisar gols no celular" follows one match, and every goal (typed or imported) sends a notification. `php artisan push:keys` generates the VAPID keys; the Docker image creates them on first boot.
- **League table** on the match page ("Classificação", the "Tabela" tab on phones), from ESPN, with the match's teams highlighted, zones and group stages. While the round is being played, live scores are applied on top ("if it ended now"), with up and down arrows, refreshed every minute.
- **Readable match addresses**: `/5/gremio-x-mirassol-campeonato-brasileiro`. The old `/jogos/5` links and outdated slugs redirect there permanently.
- **Link previews** for match pages: per-match title and description, Open Graph and Twitter Card tags, `SportsEvent` structured data, and a 1200×630 preview image drawn with the crests and the live score.
- **Share buttons** on match pages for WhatsApp, X, Facebook and Telegram, plus copy link and the native share sheet on phones.
- **`TRUSTED_PROXIES` setting** for running behind a reverse proxy that terminates HTTPS.

## [1.0.0] - 2026-12-01

### Added

- **Live match pages**: a live scoreboard, play-by-play, lineups drawn on a pitch and match stats, all updated over WebSockets with Laravel Reverb.
- **Narrator panel** to run a match: halves, goals, cards, substitutions and free-text plays.
- **Stats visibility switch**: shows or hides match stats on the public page.
- **Team editor** with crests drawn from six shapes, uploaded or linked from a URL, plus squad management.
- **Roles and permissions**: a master account that can't be deleted, and panel users with the `narrate`, `manage_games`, `manage_teams` and `manage_users` permissions.
- **Brazilian Portuguese** for the UI, validation and auth messages.
- **App icon**, favicon and web app manifest.
- **Docker Compose** setup with FrankenPHP and Reverb, SQLite in a volume, and demo data on first boot.
- **CI** that runs lint, type checks, static analysis and the test suite.

[Unreleased]: https://github.com/tiagomaker/lanceaovivo/compare/v1.7.0...HEAD
[1.7.0]: https://github.com/tiagomaker/lanceaovivo/compare/v1.6.0...v1.7.0
[1.6.0]: https://github.com/tiagomaker/lanceaovivo/compare/v1.5.0...v1.6.0
[1.5.0]: https://github.com/tiagomaker/lanceaovivo/compare/v1.4.0...v1.5.0
[1.4.0]: https://github.com/tiagomaker/lanceaovivo/compare/v1.3.0...v1.4.0
[1.3.0]: https://github.com/tiagomaker/lanceaovivo/compare/v1.2.0...v1.3.0
[1.2.0]: https://github.com/tiagomaker/lanceaovivo/compare/v1.1.0...v1.2.0
[1.1.0]: https://github.com/tiagomaker/lanceaovivo/compare/v1.0.0...v1.1.0
[1.0.0]: https://github.com/tiagomaker/lanceaovivo/releases/tag/v1.0.0
