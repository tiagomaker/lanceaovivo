# Changelog

All notable changes to this project are documented here. The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and the project uses [Semantic Versioning](https://semver.org/).

## [Unreleased]

### Added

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
