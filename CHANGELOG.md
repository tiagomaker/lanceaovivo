# Changelog

All notable changes to this project are documented here. The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and the project uses [Semantic Versioning](https://semver.org/).

## [Unreleased]

### Fixed

- Importing a match from the search list while the automatic import was saving its own matches failed with "Não foi possível importar esse jogo agora" (the database refused a second writer). Transactions now wait for their turn to write, an import no longer holds the database while it downloads squads or crests, and if the database is still busy the search list says so.
- Errors never reach people as Laravel's page in a pop-up or as a database message: a form goes back with a plain message, a page that can't be shown opens the site's error page, a background refresh fails quietly. Requests made by votes, alerts and imports say what went wrong (no connection, page open too long, too many tries).
- Odd input no longer ends in a server error: the search list's address filters, the sign-in rate limit, the password change and the channel sign-up all answered 500 to a field sent as a list.
- A match whose source listed the same player twice failed every update with a database error (no score, no lances). Each player now counts once, a lineup that can't be saved no longer blocks the rest of the update, and the narrator sees a plain message instead of the database error.

### Added

- The site's own error pages (404, 403, 419, 429, 500, 503 and the rest), in Portuguese and in the site's look, standing alone so they show even when the app is broken.
- Account e-mails with the site's identity: logo and colors, the person's name, the channel's name, how long the link lasts, and a footer with the site's address.
- **Especial Grenal** at `/grenal`: the last round of Grêmio (stayed up) and Inter (relegated), from the Grêmio side, with the matches and goals, the bottom of the table, a satire section, news headlines and YouTube videos from public feeds of the clubs, Porto Alegre radios and fans, today's schedule of football shows on TV, radio and YouTube, and the radios to listen live.
- **Importação automática** for the site master: tick competitions (Brazilian, main European leagues, national teams, with a **Seleção Brasileira** option that follows Brazil in every competition) and the site imports their matches for today and the next days by itself, with automatic narration on. A few matches per turn, each one only once; deleted matches don't come back. **Buscar agora** searches right away.
- Eliminatórias Sul-Americanas, Copa América and international friendlies on the "Buscar jogos" list.
- Match updates run through a queue, one match at a time, and the site's traffic gives it a short turn every few seconds (after the response is sent), so feeds keep moving when the host's cron runs only every 15 to 30 minutes. The search list imports several clicked matches one after the other ("Na fila").
- **Analytics** page for the site master: people online now and on which page, today's peak, views per hour and visitors per day, top pages, traffic sources and devices, and per match the audience, poll split, man-of-the-match ranking, reactions and goal alerts. Refreshed at most once a minute; robots, link previews and logged-in users are not counted, and visitors are stored only as an anonymous hash.
- "Importar" on the search list imports in the background, several at a time; each button turns into "Já importado: narrar".
- Terra as a source for automatic narration: paste a match's "ao vivo" link (`terra.com.br/…/ao-vivo/…/12345/`) to import it and keep it in sync. Score, period, goals, cards, subs and the minute-by-minute narration come from the page; lineups, stats, venue and referee from the data Terra loads with it, when the page names the match there.
- In production, old addresses and `www` redirect to `APP_URL` keeping the path, and HTTP redirects to HTTPS.
- Caching for heavy traffic: match pages, fan poll counts and games lists are shared between visitors for a few seconds and refreshed as soon as the narrator saves; SQLite runs in WAL mode; long browser caching for built assets, crests and icons; the unused WebSocket path no longer starts PHP. See "Running under heavy traffic" in the README.
- Channels: public sign-ups on the hosted domain (`meu.lanceaovivo.com.br/slug`). Each channel has its own teams, games, narration and team of narrators, with the same features as the main site, separate logins and limits per channel. The main site's master can open any channel under **Canais** to edit or delete its accounts, teams and games, and suspend or delete the channel.
- League table on the match page ("Classificação", the "Tabela" tab on phones), from ESPN, with the match's teams highlighted, zones and group stages. While the round is being played, live scores are applied on top ("if it ended now"), with up and down arrows, refreshed every minute.
- Readable match addresses: `/5/gremio-x-mirassol-campeonato-brasileiro`. The old `/jogos/5` links and outdated slugs redirect there permanently.
- Crowd features on the public match page: a "Quem vence?" poll, a "Craque do jogo" vote from the second half on and emoji reactions under each lance, counted live over Reverb. The narrator follows the numbers in a new **Torcida** card and can switch them off per match.
- Goal alerts with Web Push: "Avisar gols no celular" follows one match, and every goal (typed or imported) sends a notification. `php artisan push:keys` generates the VAPID keys; the Docker image creates them on first boot.
- Automatic narration. "Buscar jogos online" lists fixtures from ESPN by competition and day and imports a match with teams, squads and crests. A scheduled `feeds:sync` keeps the score, clock, key events, play-by-play, lineups and stats up to date every 1 or 2 minutes. Matches can also follow a pasted ESPN, ge or UOL link, and the narrator's own lances, edits and deletions are kept. Imported teams keep a stored copy of the source's crest, so shared links show the real crest; `php artisan feeds:crests` does the same for teams imported earlier.
- Public match pages with a live scoreboard, play-by-play, lineups drawn on a pitch and match stats, all updated over WebSockets with Laravel Reverb.
- Narrator panel to run a match: halves, goals, cards, substitutions and free-text plays.
- Toggle that shows or hides match stats on the public page.
- Team editor with crests drawn from six shapes, uploaded or linked from a URL, plus squad management.
- Master account that can't be deleted, and panel users with the `narrate`, `manage_games`, `manage_teams` and `manage_users` permissions.
- Brazilian Portuguese translations for the UI, validation and auth messages.
- App icon, favicon and web app manifest.
- Link previews for match pages: per-match title and description, Open Graph and Twitter Card tags, `SportsEvent` structured data, and a 1200×630 preview image drawn with the crests and the live score.
- Share buttons on match pages for WhatsApp, X, Facebook and Telegram, plus copy link and the native share sheet on phones.
- `TRUSTED_PROXIES` setting for running behind a reverse proxy that terminates HTTPS.
- Docker Compose setup with FrankenPHP and Reverb, SQLite in a volume, and demo data on first boot.
- CI that runs lint, type checks, static analysis and the test suite.
