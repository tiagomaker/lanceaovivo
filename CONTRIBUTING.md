# Contributing

Thanks for helping improve Lance ao Vivo.

## Before you start

- For bugs, open an issue with steps to reproduce, what you expected and what happened.
- For new features, open an issue first so we can agree on the approach before you write code.
- For security problems, don't open an issue. Follow [SECURITY.md](SECURITY.md).

## Setting up

You need PHP 8.3+, Composer, Node 22+ and SQLite.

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

## Commit messages

Use a short imperative summary, such as "Add penalty shoot-out events". Add a body when the reason for the change isn't obvious.

## Pull requests

Fill in the pull request template. Include screenshots for UI changes. CI must pass before review.
