<p align="center">
  <img src="public/icon-192.png" width="96" height="96" alt="Lance ao Vivo icon">
</p>

<h1 align="center">Lance ao Vivo</h1>

<p align="center">
  Real-time football play-by-play. The narrator updates the match in a panel and every viewer sees the score, lineups, events and stats change instantly, no refresh needed.
</p>

<p align="center">
  <b>Live at <a href="https://lanceaovivo.com.br">lanceaovivo.com.br</a></b> · create your own channel at <a href="https://meu.lanceaovivo.com.br">meu.lanceaovivo.com.br</a>
</p>

<p align="center">
  <a href="https://github.com/tiagomaker/lanceaovivo/actions/workflows/tests.yml"><img src="https://github.com/tiagomaker/lanceaovivo/actions/workflows/tests.yml/badge.svg" alt="tests"></a>
  <img src="https://img.shields.io/badge/PHP-8.4%2B-777BB4?logo=php&logoColor=white" alt="PHP 8.4+">
  <img src="https://img.shields.io/badge/Laravel-13-FF2D20?logo=laravel&logoColor=white" alt="Laravel 13">
  <img src="https://img.shields.io/badge/Vue-3-4FC08D?logo=vuedotjs&logoColor=white" alt="Vue 3">
  <a href="LICENSE"><img src="https://img.shields.io/badge/license-MIT-0f3d2e" alt="MIT license"></a>
</p>

<p align="center">
  <img src="docs/screenshots/game.png" alt="Public match page with scoreboard, play-by-play and lineups" width="860">
</p>

The interface is in Brazilian Portuguese. Code, docs and commit history are in English.

## What's new

<!-- changelog:start generated from CHANGELOG.md by `php artisan changelog:readme`: edit the changelog, not this list -->

**[Unreleased](CHANGELOG.md#unreleased)** · on `main`, not released yet

- Added: Football news · Contact form
- Changed: Dependencies up to date
- Fixed: A source's score survives typed lances · A typed minute puts the lance in its half · Schedulers no longer land on a 403 · Match clock on time · Phone layouts · Live updates in local development

**[1.3.0](CHANGELOG.md#130---2026-12-03)** · 3 Dec 2026

- Added: Error pages in the site's look · Account e-mails with the site's identity · Especial Grenal · Importação automática · More competitions on "Buscar jogos"
- Fixed: Importing during the automatic import · No technical errors on screen · Odd input answered with a message

**[1.2.0](CHANGELOG.md#120---2026-12-02)** · 2 Dec 2026

- Added: Channels · Caching for heavy traffic · One address for the site · Terra as a source · Import several matches at once · Analytics · Match updates without a per-minute cron
- Fixed: ESPN from hosting servers · Repeated player in a source's lineup

Every version, with the details, is in [CHANGELOG.md](CHANGELOG.md).
<!-- changelog:end -->

## Features

- **Live everywhere.** Score, clock state, events, lineups and stats are broadcast over WebSockets with [Laravel Reverb](https://reverb.laravel.com). Open the same match on a phone and a laptop and watch both move together.
- **Narrator panel.** One screen to run a match: start, pause and end each half, log goals, cards, substitutions and free-text plays, and fix mistakes as they happen.
- **Automatic narration.** "Buscar jogos online" lists a competition's fixtures for any day and imports a match with its teams, squads and crests. From then on the scoreboard, clock, key events, play-by-play, lineups and stats fill in on their own every 1 or 2 minutes. You can also paste the match link from ESPN, ge, UOL or Terra. The narrator keeps typing their own lances in the same timeline, and imported lances they edit or delete stay that way. See [Automatic narration](#automatic-narration).
- **Channels: public sign-ups.** Anyone can create a channel on the hosted domain (`meu.<your domain>/their-name`) and run their own teams, lineups and narration with everything the main site has, team members included. The main site keeps working as before; its master can suspend or delete channels.
- **League table, live.** The match page shows the competition's table from ESPN with both teams highlighted. During the round it applies the live scores and shows where everyone would finish if the games ended now, refreshing every minute. Matches from ge, UOL, Terra or created by hand find their table by competition name.
- **The crowd joins in.** The public page has a "Quem vence?" poll, a "Craque do jogo" vote that opens in the second half, and emoji reactions under each lance, all counted live. Visitors stay anonymous: only a keyed hash of a cookie is stored. The narrator sees the numbers in the control room and can switch it all off per match.
- **Goal alerts on the phone.** "Avisar gols no celular" subscribes the browser to one match with Web Push. Every goal sends a notification with the score and the scorer, whether the narrator typed it or the automatic narration brought it in. On iPhone this needs the site added to the home screen first.
- **Lineups on a pitch.** Starters are drawn in formation, with the bench underneath.
- **Match stats with a visibility switch.** Possession, shots, corners and the rest save as you type. A checkbox decides whether the public page shows them.
- **Club crests your way.** Draw one from six shapes and two colours, upload an image, or point to an image URL.
- **Roles and permissions.** A master account that cannot be deleted, plus panel users who only get what they need: narrate, manage games, manage teams or manage users.
- **Made to be shared.** Every match page has its own title, description, Open Graph and Twitter Card tags and `SportsEvent` structured data, so a link pasted into WhatsApp, X or Facebook shows the teams, the score and the status. The preview image is drawn on the fly with the crests and the current score. Share buttons for WhatsApp, X, Facebook and Telegram sit under the scoreboard, plus copy link and the phone's own share sheet.
- **Installable.** Web app manifest, maskable icons and a theme colour, so it can be added to a phone's home screen.

## Screenshots

| Home                                                                                                          | Narrator panel                                                                                                |
| ------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------- |
| <img src="docs/screenshots/home.png" alt="Home page listing live, upcoming and finished matches" width="420"> | <img src="docs/screenshots/narration.png" alt="Narrator panel for a live match" width="420">                  |
| **Team and squad**                                                                                            | **Panel users and permissions**                                                                               |
| <img src="docs/screenshots/team.png" alt="Team editor with crest designer and squad" width="420">             | <img src="docs/screenshots/user-form.png" alt="Form to invite a panel user and pick permissions" width="420"> |
| **Sign in**                                                                                                   | **Match on a phone**                                                                                          |
| <img src="docs/screenshots/login.png" alt="Sign-in page" width="420">                                         | <img src="docs/screenshots/game-mobile.png" alt="Public match page on a phone" width="200">                   |

## Quick start with Docker

```bash
git clone https://github.com/tiagomaker/lanceaovivo.git
cd lanceaovivo
docker compose up -d --build
```

| What             | Where                                 |
| ---------------- | ------------------------------------- |
| Public site      | http://localhost:8000                 |
| Narrator panel   | http://localhost:8000/admin/jogos     |
| WebSocket server | ws://localhost:8090                   |
| Demo login       | `admin@lanceaovivo.test` / `password` |

Compose starts three containers from the same image: `app` (FrankenPHP on port 8000), `reverb` (WebSocket server on port 8090) and `scheduler` (runs the automatic narration every minute). The SQLite database lives in the `data` volume. Migrations and demo data run on the first boot: four teams, a small tournament and a few matches.

```bash
docker compose down      # stop everything, keep the database
docker compose down -v   # stop and wipe the database; the next `up` reseeds it
```

### Configuration

Put overrides in a `.env` file next to `docker-compose.yml`, or export them in the shell.

| Variable                                                 | Default                           | Notes                                                                                                                                    |
| -------------------------------------------------------- | --------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------- |
| `APP_PORT`                                               | `8000`                            | Host port for the web app.                                                                                                               |
| `REVERB_PUBLIC_PORT`                                     | `8090`                            | Host port for WebSockets. Baked into the front-end bundle, so rebuild with `--build`.                                                    |
| `PUBLIC_HOST`                                            | `localhost`                       | Host name browsers use to reach both ports. Also baked into the bundle.                                                                  |
| `REVERB_APP_ID` / `REVERB_APP_KEY` / `REVERB_APP_SECRET` | demo values                       | Change these for anything that isn't your own machine.                                                                                   |
| `APP_URL`                                                | from `PUBLIC_HOST` and `APP_PORT` | Public address of the site, used in e-mails and console output.                                                                          |
| `TRUSTED_PROXIES`                                        | empty                             | Set to your reverse proxy's IP (or `*`) when it terminates HTTPS, so shared links and preview images use `https://` and the public host. |
| `VAPID_PUBLIC_KEY` / `VAPID_PRIVATE_KEY`                 | generated on first boot           | Keys for goal alerts, stored in the data volume. Changing them drops every subscription. Generate your own with `php artisan push:keys`. |

> [!IMPORTANT]
> The defaults are for local use. Before exposing the app, change the Reverb credentials, sign in as the master account and replace its e-mail and password, and put both ports behind HTTPS.

## Roles and permissions

The first account created by the seeder is the **master**. It always has every permission, can't be deleted, and also oversees every channel (see [Channels](#channels)). Change its e-mail and password before going live. A channel's creator is the master of that channel only. Everyone else gets a combination of:

| Permission     | Lets the user                                                      |
| -------------- | ------------------------------------------------------------------ |
| `narrate`      | Open the live screen of a match: events, score, lineups and stats. |
| `manage_games` | Create, edit and delete matches.                                   |
| `manage_teams` | Create teams, crests and squads.                                   |
| `manage_users` | Invite people to the panel and choose what each one can do.        |

Anyone with `narrate` or `manage_games` can see the match list. Permissions are enforced with Laravel gates on the routes and mirrored in the UI.

## Channels

The hosted domain (`HOSTED_DOMAIN`, by default `meu.` plus the host of `APP_URL`) is where public sign-ups live:

- `/` explains channels and links to sign-up; `/cadastro` creates a channel and its master account, and the panel opens once the e-mail address is confirmed, so mail must be configured.
- `/{slug}` lists a channel's games, and `/{slug}/{id}/{match-slug}` is a match page, with the same live updates, polls, alerts and previews as the main site.
- The panel, login and settings use the same paths as on the main site. An account belongs to one domain: main site accounts sign in on the main domain, channel accounts on the hosted one, and every panel route only reaches records of the user's own channel.
- Whoever signs up is the channel's master and can invite people with the usual permissions. Limits per channel (`CHANNEL_MAX_TEAMS`, `CHANNEL_MAX_GAMES`, `CHANNEL_MAX_MEMBERS`, `CHANNEL_MAX_FEEDS`) keep one sign-up from filling the server.
- The main site's master sees every channel under **Canais**. Opening one lists its accounts, teams and games, and the master can edit or delete any of them, narrate its matches, suspend the channel (the page goes offline, its team is signed out and its feeds stop) or delete it with everything in it. Other main-site accounts never reach channel records, whatever their permissions.

Point the hosted domain at the same app (a DNS record and, behind a web server, the same document root). Locally, `meu.localhost` resolves to your machine in most browsers.

## Local development

Requirements: PHP 8.4+, Composer, Node 22+ and SQLite.

```bash
composer setup   # install deps, create .env, generate key, migrate, build assets
php artisan db:seed
composer dev     # Laravel server, queue, scheduler, Reverb and Vite together
```

Then open http://localhost:8000.

## Automatic narration

A match can follow an online source by itself. In the panel, **Jogos → Buscar jogos online** lists the fixtures of a competition on a given day (Brasileirão A and B, Copa do Brasil, Libertadores, Sul-Americana, state leagues, the big European leagues and more). **Importar** creates the match with both clubs, their squads and crests, and switches the feed on. A link pasted on that screen, or on the live screen of a match you already created, works too.

| Source | How to use it                                                          | What it brings                                                                                         |
| ------ | ---------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------ |
| ESPN   | Fixture list, or a link like `espn.com.br/futebol/partida/_/jogoId/…`  | Score, clock, key events, play-by-play in Portuguese, lineups with formation, stats, venue and referee |
| ge     | Link to the match's "tempo real" page (`ge.globo.com/…/jogo/…`)        | Score, period, key events, the ge narration, lineups with formation, stats, venue and referee          |
| UOL    | Link to the match page on `placar.uol.com.br`                          | Score, period, goals, cards and subs, the UOL narration and lineups                                    |
| Terra  | Link to the match's "ao vivo" page (`terra.com.br/…/ao-vivo/…/12345/`) | Score, period, goals, cards and subs, the Terra narration, lineups, stats, venue and referee           |

How it behaves:

- Due matches wait in a queue and are updated one at a time (`App\Feeds\FeedQueue`). `php artisan schedule:work` (or a cron calling `schedule:run`) works through it every minute. Each match polls every 1, 2 or 5 minutes while it is live, every 10 to 30 minutes before kickoff, and stops one pass after full time.
- Shared hosting often lets cron run only every 15 to 30 minutes, so the site's own traffic also gives the queue a turn: every 15 seconds at most, after a response has gone out, one request updates up to 4 due matches for up to 20 seconds, and only one turn runs at a time (`RunDueWork`; `BACKGROUND_WORK*` in `.env`). With a live match open, its visitors keep it moving.
- The same match is never updated twice at once: the queue, **Atualizar agora** and an import share a lock. On the search list, several **Importar** clicks wait in line ("Na fila") and are imported one after the other.
- The **Narração automática** card on the live screen shows the source and the last update. It can pause the feed, change the interval, run an update now and pick what the feed may touch: score and clock, key events, play-by-play, lineups, stats, venue and referee.
- Lances typed in the panel are never touched. An imported lance the narrator edits is no longer overwritten, and one they delete doesn't come back. A key event that disappears from the source, like a goal ruled out by VAR, is removed, and the source's score always wins.
- Clubs and players are matched by name (and shirt number) before anything is created, so the same club imported from two sites stays one team.
- Failures back off and show on the card; after 10 in a row the feed pauses itself. A lineup that can't be saved is logged and skipped, and the rest of the update (score, lances, stats) still goes in; a player listed twice by the source counts once.

`php artisan feeds:sync --game=ID` updates one match on demand. `FEEDS_ENABLED=false` switches every feed off.

### Automatic import

The main site's master can let the site find and import matches by itself under **Importação automática**: tick the competitions (Brazilian, the main European leagues, the national teams and more; **Seleção Brasileira** follows Brazil in friendlies, qualifiers, Copa América and the World Cup), choose how far ahead to look (today, today and tomorrow, or the next 3 days) and switch it on. Each match found is imported into the main site with automatic narration on, exactly as **Importar** does.

- The search runs every 15 minutes, driven by the site's traffic like the update queue, and by `php artisan games:auto-import` in the scheduler. Each turn imports at most 3 matches for up to 40 seconds, soonest kickoff first; when matches are left over, the next turn comes a minute later (`AUTO_IMPORT_*` in `.env`). Fixture lists are cached for 20 minutes.
- A match is imported once (`auto_imports` table): a match the master deletes doesn't come back, and one imported by hand is left alone. A failed import is tried again after 10 minutes, 3 times in all.
- **Buscar agora** runs a search right away. The screen lists the last search and the matches imported automatically, with a link to narrate each one.
- Matches waiting for kickoff poll only every 10 to 30 minutes and finished matches stop polling, so importing a few days ahead adds little load.

None of these sources offers an official public API, so a site change can break a source until its reader is updated. The narration text belongs to each site. Check their terms before you republish it on a public site, or switch **Narração lance a lance** off and keep only the facts: score, events, lineups and stats.

## Especial Grenal (`/grenal`)

A special page about Grêmio and Inter after the last round of the 2026 Brasileirão (Grêmio stayed in Série A, Inter went down), told from the Grêmio side and with a satire section marked as such. It brings together:

- The last match of each club from the site itself, with the goals and a link to the play-by-play, and the bottom of the Série A table from ESPN.
- News headlines from public RSS feeds (ge RS per club, Rádio Guaíba, Rádio Grenal and Google News for GZH, Correio do Povo and others) and videos from the clubs', radios' and fans' YouTube channels, read from their public feeds. Headlines only link to the source. General sources only bring items that name a club, and the same headline from two feeds shows once. The list is kept and refreshed every 10 minutes after a page view, so nobody waits for the sources; a source that fails keeps its last items.
- Today's schedule of football shows on TV, radio and YouTube (national and RS), with what is on air now, and links to listen to the Porto Alegre radios live.

Everything is configured in `config/grenal.php`: feeds, channels, radios and the weekly schedule (with one-off shows by date). Its share image is `public/og-grenal.png`.

## Polls, reactions and goal alerts

Polls and reactions are on for every match. Untick **Enquetes e reações na página pública** in the **Torcida** card on the narration screen to hide them; the votes already cast are kept.

Goal alerts need a VAPID key pair. The Docker image creates one in the data volume on first boot. For local development, run `php artisan push:keys` once and paste the two lines into `.env`. Browsers only allow Web Push on `https://` or `localhost`.

> [!NOTE]
> Laravel Herd Lite's PHP looks for `openssl.cnf` in a folder that doesn't exist, so it can't create the keys that Web Push needs. Start PHP with `OPENSSL_CONF=/etc/ssl/openssl.cnf` (for example `export OPENSSL_CONF=/etc/ssl/openssl.cnf` in your shell profile) for `push:keys` and for the queue worker that sends the alerts.

## Analytics

The main site's master gets an **Analytics** page in the panel: people online now (active in the last 5 minutes) and on which page, today's peak, page views per hour and visitors per day, the most viewed pages, where visitors come from and on what device, and, for each match, its audience, the "Quem vence?" poll split, the "Craque do jogo" ranking, reactions and goal alerts. The numbers are rebuilt at most once a minute.

Only the public pages count, and only people: robots, link previews (WhatsApp, social networks) and anyone logged in to the panel are left out. Visitors are stored as an HMAC of their anonymous cookie, never an IP address. An opened page writes a few small rows after the response has gone out; a live page refreshing in the background writes at most once a minute per visitor, to keep them online. The scheduler counts who is online every minute and prunes old detail every night (page views per hour are kept for good). `ANALYTICS_ENABLED=false` stops the counting.

## Running under heavy traffic

Without a WebSocket server (shared hosting), every open match page reloads its data every 15 seconds. The app is built so that a busy match costs little:

- **Shared copies of live data.** The match page (score, lineups, narration), the fan poll counts and the games lists are cached for a few seconds and shared by every visitor (`App\Support\LiveCache`). Anything the narrator or a feed saves clears the copy at once, so nobody waits for the expiry.
- **SQLite in WAL mode** with a busy timeout, so visitors keep reading while votes and narration are written (`DB_JOURNAL_MODE`, `DB_BUSY_TIMEOUT`, `DB_SYNCHRONOUS`). Transactions start `IMMEDIATE` (`DB_TRANSACTION_MODE`): each one takes its turn to write when it begins and waits behind another writer, instead of failing halfway with "database is locked". Nothing is fetched from a source while a transaction is open (squads before the import, crests after it).
- **File cache and sessions** in production (`CACHE_STORE=file`, `SESSION_DRIVER=file`): the only database writes on a page view are the analytics, after the response is sent and at most once a minute per visitor for live pages.
- **Browser caching** in `public/.htaccess`: built assets and crests are kept for a year (their names change when they do), icons for a week. The dead WebSocket path is answered by Apache without starting PHP.
- `php artisan optimize` after each deploy caches the config, routes, events and views.

In production the site answers only on `APP_URL` and the channels domain (`HOSTED_DOMAIN`): any other name pointing at the server (an old address, `www`) is sent to `APP_URL` with a 301 keeping the path, and plain HTTP moves to HTTPS (`RedirectToCanonicalHost`).

With WAL, recent writes can sit in `database.sqlite-wal` for a while: back up with `sqlite3 database.sqlite ".backup copy.sqlite"`, or run `PRAGMA wal_checkpoint(TRUNCATE)` before copying the file.

## Errors and e-mails

People never see a technical error. Inside the app's screens (`App\Http\Errors\FriendlyErrors`):

- A form that fails goes back to its page with a plain message (a refusal keeps the reason written for people, such as "Só o próprio master pode alterar a conta master.").
- A page that can't be shown (gone, no access) loads in full as the site's own error page, never as Laravel's page in a pop-up.
- A background refresh that fails is left alone: the page waits for the next one.
- Votes, reactions, goal alerts and imports from the search list (`resources/js/lib/json.ts`) say what happened: no connection, page open too long, too many tries, or a failure on our side.

The error pages (`resources/views/errors`, 401 to 503 plus `4xx`/`5xx`) are plain HTML in the site's look, with no Vite and no database, so they show even when the app itself is broken. With `APP_DEBUG=true`, developers keep Laravel's own screens for server errors.

The account e-mails (confirm the address, reset the password) go out in the site's voice: the person's first name, their channel's name, how long the link lasts. The look (pitch green header with the logo, amber button, footer) lives in `resources/views/vendor/mail`; the texts in `AppServiceProvider::configureAccountEmails()`. They are sent from `MAIL_FROM_ADDRESS` as `MAIL_FROM_NAME`.

`tests/Feature/BadInputTest.php` sends odd input to every form and page of the site (lists in place of text, huge text and numbers, impossible dates, unknown ids) and fails on any server error.

## Tests and checks

```bash
composer ci:check
```

This runs the same steps as CI:

- front-end lint and formatting;
- TypeScript type checks;
- Pint;
- PHPStan (Larastan);
- the PHPUnit suite, which covers match flow, automatic narration, crests, auth and user management.

## Tech stack

| Layer     | Tools                                                      |
| --------- | ---------------------------------------------------------- |
| Back end  | Laravel 13, Fortify, Reverb, SQLite                        |
| Front end | Inertia 3, Vue 3, TypeScript, Tailwind CSS 4, Laravel Echo |
| Tooling   | Vite+, Wayfinder, Pint, PHPStan                            |
| Runtime   | FrankenPHP in Docker                                       |

## Project layout

```text
app/Http/Controllers/Admin   narrator panel, match import, teams, users
app/Feeds                    automatic narration: sources (ESPN, ge, UOL, Terra), sync, import
app/Events                   broadcast events for live updates
app/Models                   Game, GameEvent, Team, Player, User
resources/js/pages           Inertia pages (public site and panel)
resources/js/lib/crest.ts    crest shapes
app/Support                  share metadata and the preview image renderer
docker/                      container entrypoint and runtime config
```

## Contributing

Issues and pull requests are welcome. Read [CONTRIBUTING.md](CONTRIBUTING.md) first. To report a vulnerability, follow [SECURITY.md](SECURITY.md).

## License

[MIT](LICENSE) © 2026 Tiago Centa
