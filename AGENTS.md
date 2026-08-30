# AGENTS.md

## Cursor Cloud specific instructions

This is a single **Symfony 7.3 (PHP 8.3)** web app — a "Music Album Review" / "Album Reviewer" platform.
It serves a server-rendered web UI (Twig + Hotwired Turbo/Stimulus), an EasyAdmin backend at
`/admin`, and a RESTful JSON API under `/api/v1` (OAuth2 password/bearer grant, docs at `/api/doc`).
There is no Node/npm build step — frontend JS is managed via Symfony AssetMapper/importmap.

### Database: SQLite (not PostgreSQL)
- Despite `compose.yaml` defining a Postgres service, this project actually runs on **SQLite**.
  All Doctrine migrations under `migrations/` are hardcoded SQLite DDL (`INTEGER PRIMARY KEY
  AUTOINCREMENT`, `CLOB`, temp-table rebuilds) and will fail on Postgres. The test env also uses SQLite.
- Dev DB: `var/data.db`. Test DB: `var/test.db`. Both live under the git-ignored `var/` dir.
- Do not try to run this app against Postgres unless you first regenerate the migrations.

### Environment variables
- Symfony's `bootEnv` requires a `.env` file to exist, but `.env` is git-ignored (only `.env.dev`
  = `APP_SECRET` and `.env.test` are committed). A working dev `.env` is created during environment
  setup and persists in the VM snapshot. If `.env` is ever missing, recreate it with at least:
  `APP_ENV=dev`, `APP_SECRET`, `DATABASE_URL="sqlite:///%kernel.project_dir%/var/data.db"`,
  `MESSENGER_TRANSPORT_DSN=doctrine://default?auto_setup=1`, `MAILER_DSN=null://null`,
  `DEFAULT_URI=http://localhost:8000`, `LASTFM_API_KEY=`, and `OAUTH_CLIENT_ID`/`OAUTH_CLIENT_SECRET`
  (reuse the values from `.env.test` so the OAuth client fixture seeds a usable API client).

### Running the dev server
- Serve with the front controller as router (verified working, static assets included):
  `php -S 127.0.0.1:8000 -t public public/index.php`
  (The Symfony CLI is also installed, so `symfony server:start -d` works too.)
- The app is at http://127.0.0.1:8000 . `/admin` 302-redirects to `/login` when unauthenticated.

### Database setup (already done in the snapshot; re-run only if `var/*.db` is missing)
- Dev: `php bin/console doctrine:database:create --if-not-exists` then
  `php bin/console doctrine:migrations:migrate --no-interaction`.
- Sample data: `composer fixtures:load` (a.k.a. `php -d memory_limit=8G bin/console
  doctrine:fixtures:load --no-interaction`). NOTE: this is heavy — `UserFixtures` seeds ~50,000 users
  (plus 10k albums, 20 genres, 60k reviews) and takes ~2–3 minutes.
- Seeded logins (password shown): `user@test.com`/`user123`, `moderator@test.com`/`moderator123`,
  `admin@test.com`/`admin123`.

### Tests
- Run: `php bin/phpunit` (suites: `Entity`, `Service`, `API`). Uses `APP_ENV=test` + SQLite `var/test.db`.
- The test SQLite schema must exist first: `APP_ENV=test php bin/console doctrine:migrations:migrate
  --no-interaction`. `tests/bootstrap.php` then seeds the OAuth client automatically.
- `phpunit.dist.xml` sets `failOnDeprecation/Notice/Warning=true`, so deprecations fail the suite.

### Lint
- `vendor/bin/php-cs-fixer check` (config `.php-cs-fixer.dist.php`, `@Symfony` ruleset). Auto-fix with
  `vendor/bin/php-cs-fixer fix`. NOTE: the checked-in code currently has pre-existing style deviations,
  so `check` exits non-zero (8) out of the box — this is expected and unrelated to your changes.

### API quick reference
- Get a token: `POST /api/v1/auth/token` with JSON `{"username":"user@test.com","password":"user123"}`.
- Use `Authorization: Bearer <access_token>`; e.g. `GET /api/v1/reviews`,
  `POST /api/v1/albums/{id}/reviews` with `{"rating":4.5,"reviewText":"..."}` (one review per user per album).
