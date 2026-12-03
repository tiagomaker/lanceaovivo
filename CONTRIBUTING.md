# Contributing

Thanks for helping improve Lance ao Vivo.

## Before you start

- For bugs, open an issue with steps to reproduce, what you expected and what happened.
- For new features, open an issue first so we can agree on the approach before you write code.
- For security problems, don't open an issue. Follow [SECURITY.md](SECURITY.md).

## Setting up

You need PHP 8.4+, Composer, Node 22+ and SQLite.

```bash
composer setup
php artisan db:seed
composer dev
```

Or run everything in containers with `docker compose up -d --build`.

## Making a change

1. Fork the repository and create a branch from `main`.
2. Keep each pull request focused on one change.
3. Add or update tests in `tests/Feature` for any behaviour you change.
4. User-facing text is Brazilian Portuguese. Code, comments and commit messages are English.
5. Run the full check before pushing:

    ```bash
    composer ci:check
    ```

    It runs front-end lint and formatting, TypeScript type checks, Pint, PHPStan and the test suite. `composer lint` and `npm run check:fix` fix most style issues automatically.

## Changelog and versions

Every change people would notice gets an entry in [CHANGELOG.md](CHANGELOG.md) under "Unreleased", in the section that fits (Added, Changed, Fixed, Removed), starting with a short **bold title**:

```markdown
- **Goal replays**: the last goal plays again on the scoreboard when someone opens the page.
```

The README's "What's new" list shows those titles for the latest versions. It is generated: run `php artisan changelog:readme` after editing the changelog (the test suite fails while the README is out of date).

Versions follow [Semantic Versioning](https://semver.org/): a new feature raises the minor number (1.3.0 → 1.4.0), fixes alone raise the patch (1.3.0 → 1.3.1). To release, on `main`:

```bash
php artisan release 1.4.0          # Unreleased becomes 1.4.0, dated today; the README follows
git commit -am "Release v1.4.0"
git tag -a v1.4.0 -m "v1.4.0"
git push --follow-tags
gh release create v1.4.0 --title v1.4.0 --notes-from-tag   # optional: the release page on GitHub
```

## Commit messages

Use a short imperative summary, such as "Add penalty shoot-out events". Add a body when the reason for the change isn't obvious.

## Pull requests

Fill in the pull request template. Include screenshots for UI changes. CI must pass before review.
