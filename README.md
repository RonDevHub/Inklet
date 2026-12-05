# Inklet

Inklet is a minimal, privacy-focused Markdown blogging platform for PHP 8.2+, PDO, SQLite, and MariaDB/MySQL. The web server document root must be `public/`.

## Local installation (SQLite)

1. Install PHP 8.2+ with `pdo_sqlite`, `mbstring`, `openssl`, and `curl`, plus Composer.
2. Run `composer install --no-dev --optimize-autoloader`.
3. Copy `.env.example` to `.env`. `APP_KEY` may remain empty on a fresh install: Inklet creates a cryptographically random key in the private `storage/app.key` file. Back up this file together with the database; it cannot be regenerated for an existing installation. A non-empty invalid `APP_KEY` is rejected.
4. Point the web server at `public/`. For local development:
   `php -S 127.0.0.1:8080 -t public public/index.php`
5. Open the site. On an installation without an administrator, Inklet automatically applies pending migrations and displays a one-time form for the blog name, username, email, and password. Setup logs the new administrator in and cannot be reopened afterward.
6. Run the focused regression checks with `composer test`.

No CLI database setup is required for normal first launch. Optional CLI alternatives are `php bin/migrate.php` for manual migrations and `php bin/create-admin.php admin@example.org 'Ein-langes-sicheres-Passwort'` for administrator creation.

The first-run form is intentionally available to the first visitor until it is claimed. Keep a new instance private or firewall it until you have completed setup.

For existing installations, keep the same `APP_KEY` configured or preserve `storage/app.key`. Inklet refuses startup rather than generating a replacement key if an administrator or prior installation data already exists.

## Docker

Copy `.env.example` to `.env` and set unique values for `APP_KEY`, `DB_PASSWORD`, and `MARIADB_ROOT_PASSWORD` (use a different password for the database user and root). Then start the stack:

```sh
docker compose pull
docker compose up -d
```

Compose pulls `ghcr.io/rondevhub/inklet:latest` and starts MariaDB 11.4 with persistent named database and application-storage volumes. The app waits for MariaDB, applies pending migrations at container startup, and listens on port 8080. Open `http://localhost:8080` to complete the one-time form with blog name, username, email, and password. The generated key and application storage persist in the `inklet_storage` volume; database contents persist in `mariadb_data`. Do not use `docker compose down -v` if you want to keep them.

The Compose stack also runs a background worker that delivers queued Mastodon posts. For a non-Docker installation, run `php bin/mastodon-worker.php` as a supervised long-running process, or schedule `php bin/maintenance.php` to process queued posts periodically.

To connect Mastodon, sign in and open **Einstellungen → Mastodon**. Create a personal access token on your Mastodon instance with account-read and status-write permissions, enter the HTTPS instance URL and token, then save. You can manually queue published posts from the dashboard or enable automatic queueing on the connection page. Tokens are encrypted with `APP_KEY`.

## Database and maintenance

SQLite is the default for standalone installations. For MariaDB/MySQL, set `DB_CONNECTION=mysql` and configure `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USERNAME`, and `DB_PASSWORD`; then run `php bin/migrate.php`. Docker Compose configures MariaDB automatically.

Schedule `php /path/to/inklet/bin/maintenance.php` from the system cron. Maintenance is CLI-only. Ensure `storage/` is writable by PHP and not exposed publicly. For production, serve HTTPS and set `SESSION_SECURE_COOKIE=true`.

## Implemented

- PDO access for SQLite and MariaDB/MySQL, with numbered, repeat-safe database migrations.
- Password-based login, CSRF checks on write forms, session ID rotation, configurable rolling login-failure limits, and administrator account controls.
- Self-service username, email, and password changes protected by the current password; administrators can create, edit, activate, suspend, reset, and delete accounts while preserving the last active administrator.
- Administrator service policies and trusted administrator-only CSS/head/footer code.
- Markdown posts, drafts, publishing, excerpts, tags, and scoped blog/post links.
- Public blog archives, search, tag filtering, RSS 2.0, and Atom 1.0 feeds.
- Encrypted Mastodon access-token storage, connection testing, instance character-limit checks, manual/automatic publishing, and a duplicate-safe retrying outbox worker.
- Content-security and browser security headers, AES-256-GCM helpers, and protected `APP_KEY` handling.
- Docker support with persistent storage.

See [IMPLEMENTATION_STATUS.md](./IMPLEMENTATION_STATUS.md) for what remains incomplete. In particular, registration confirmation and outbound email, CAPTCHA/TOTP, secure media uploads, richer blog design/editor tools, and full remote Mastodon integration testing remain unfinished. Do not expose multi-user registration publicly until confirmation and email flows are completed and tested.
