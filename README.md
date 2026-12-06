<h1 align="center">
  <img src="public/assets/favicon.svg" height="50"><br>
  Inklet
</h1>

<div align="center">

![Created](https://mini-badges.rondev.de/forgejo/RonDevHub/Inklet/created-at/*/*/en) ![GitHub Repo stars](https://mini-badges.rondev.de/forgejo/RonDevHub/Inklet/lastcommit/*/*/en) ![GitHub Repo stars](https://mini-badges.rondev.de/github/RonDevHub/Inklet/stars/*/*/en) ![GitHub Repo stars](https://mini-badges.rondev.de/github/RonDevHub/Inklet/issues/*/*/en) ![GitHub Repo language](https://mini-badges.rondev.de/forgejo/RonDevHub/Inklet/language/*/*/en) ![GitHub Repo license](https://mini-badges.rondev.de/github/RonDevHub/Inklet/license/*/*/en) ![GitHub Repo release](https://mini-badges.rondev.de/github/RonDevHub/Inklet/release/*/*/en) ![GitHub Repo release](https://mini-badges.rondev.de/github/RonDevHub/Inklet/forks/*/*/en) ![GitHub Repo downlods](https://mini-badges.rondev.de/github/RonDevHub/Inklet/downloads/*/*/en) ![GitHub Repo stars](https://mini-badges.rondev.de/github/RonDevHub/Inklet/watchers) [![status-badge](https://ci.commitcloud.net/api/badges/4/status.svg)](https://ci.commitcloud.net/repos/4) 

[![Buy me a coffee](https://mini-badges.rondev.de/icon/cuptogo/Buy_me_a_Coffee-c1d82f-222/for-the-badge "Buy me a coffee")](https://www.buymeacoffee.com/RonDev)
[![Buy me a coffee](https://mini-badges.rondev.de/icon/cuptogo/ko--fi.com-c1d82f-222/for-the-badge "Buy me a coffee")](https://ko-fi.com/U6U31EV2VS)
[![Pizza Power](https://mini-badges.rondev.de/icon/paypal/PayPal/for-the-badge "Pizza Power")](https://www.paypal.com/donate/?hosted_button_id=PWY939TPCQ3RA)
[![Bitcoin Power](https://mini-badges.rondev.de/icon/bitcoin/Bitcoin-ff7b00/for-the-badge/-666666 "Bitcoin Power")](https://btc-sharer.s3cr.net/v/Vv7pQfYHW3HDqOkKujhGo8DOokNoA9FD_v3pyzFLMHZKR1gyTFJRQ1A5RWZmM09hTjI5SFZsY2ZlQThGWVZPazBnbHczaTJ6UzVWZVVGcnYwMWEr)
</div>
<hr>

Inklet is a minimal, privacy-focused Markdown blogging platform for PHP 8.2+, PDO, SQLite, and MariaDB/MySQL. The web server document root must be `public/`.

## Local installation (SQLite)

1. Install PHP 8.2+ with `pdo_sqlite`, `mbstring`, `openssl`, `curl`, and `dom`, plus Composer.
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

Set **Administration → Allgemein → Öffentliche Seitenadresse** to your externally reachable HTTPS origin, for example `https://blog.example.org`. This trusted setting takes precedence over `APP_URL` for blog links, OAuth, mail, feeds, and the worker; HTTP is accepted only for local testing. Configure TLS on your reverse proxy and set `SESSION_SECURE_COOKIE=true` when using HTTPS. Do not rely on untrusted forwarded host headers.

To connect Mastodon, sign in and open **Einstellungen → Mastodon**. Start the OAuth flow for your HTTPS instance, or add a personal access token with account-read and status-write permissions. Multiple accounts are supported up to the administrator-configured per-user limit. You can manually queue published posts from the dashboard or enable automatic queueing per account. Tokens are encrypted with `APP_KEY`.

The application and worker need DNS and direct outbound HTTPS access on port 443 to the Mastodon instance. Inklet validates and pins public DNS addresses, trying the available IPv4 and IPv6 addresses; private addresses, redirects, and HTTP proxies are not used.

## Import and export

Use **Dashboard → Beiträge importieren und exportieren** to download an Inklet JSON export containing posts, drafts, tags, and attached or locally referenced blog media. Keep it private: it includes drafts. Blog design settings and externally hosted images are not exported. Import an Inklet JSON export or WriteFreely CSV (`id,slug,blog,url,created,title,body`); repeated imports skip already imported source IDs without overwriting existing posts, including posts imported before this change. Imports do not trigger Mastodon publishing. CSV records with a blog and slug are treated as published; those without are imported as drafts. CSV does not record private-collection visibility, so review the file and publication consequences first.

For WriteFreely, the first line of `body` becomes the title with Markdown formatting removed, even when the CSV `title` is populated. The remaining lines keep their Markdown; literal `\n`, literal `\r\n`, and actual line breaks are read as newlines. If the first line is empty, the CSV title or a generated title is used. If no content remains after the first line, the complete body is retained to avoid importing an empty post. CSV slugs are used when present, normalized to Inklet's slug format and suffixed on collisions. Saving a post without changing its title preserves its slug. External images remain external links.

The maximum import/export file size is 50 MiB, and PHP's upload limits also apply. The Docker image sets `upload_max_filesize=50M` and `post_max_size=52M`; standalone installations may need matching PHP settings.

## Database and maintenance

SQLite is the default for standalone installations. For MariaDB/MySQL, set `DB_CONNECTION=mysql` and configure `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USERNAME`, and `DB_PASSWORD`; then run `php bin/migrate.php`. Docker Compose configures MariaDB automatically.

Maintenance cleans expired records and processes up to 20 queued Mastodon jobs per run. It can also delete inactive non-admin users if that administrator setting is enabled. Run it daily or more frequently if needed. Ensure `storage/` is writable by PHP and not exposed publicly. For production, serve HTTPS and set `SESSION_SECURE_COOKIE=true`.

### External cron service

The secret URL under **Administration → Allgemein → Externer Cronjob** runs the same maintenance using an HTTP GET. Configure a trusted cron provider to call it, for example every five minutes. The last five authenticated HTTP calls and their results are shown there; CLI runs are not listed. A failed maintenance run returns HTTP 500 and details are written to the server log. Mastodon delivery failures remain visible in the Mastodon outbox.

The URL is a credential: anyone who knows it can run maintenance, including configured inactive-user deletion. Use HTTPS, do not publish or share the URL, and restrict access to provider, proxy and web-server logs because request URLs may be recorded. Set the public site URL in administration before copying the link. Concurrent maintenance runs using the same storage directory are prevented by a lock.

### Cron with Docker Compose

The `inklet-worker` service already handles Mastodon every 20 seconds; do not start a second long-running worker from cron. After deploying the current Compose file and image, check `docker compose ps` and `docker compose logs --tail=100 inklet-worker` in the Compose directory. The host cron user needs permission to use Docker and write the chosen log file. Replace the example paths with absolute paths and first test the one-shot command manually:

```sh
cd /srv/inklet && docker compose exec -T -u www-data inklet php bin/maintenance.php
crontab -e
```

For example, add this line to run maintenance every five minutes (the application container must be running):

```cron
*/5 * * * * cd /srv/inklet && /usr/bin/docker compose exec -T -u www-data inklet php bin/maintenance.php >> /var/log/inklet-maintenance.log 2>&1
```

Check the log and **Einstellungen → Mastodon → Letzte Veröffentlichungen** or the per-account dashboard status for errors. `pending` means queued, not sent; `retry` includes the latest error and is retried with backoff, while `failed` can be manually requeued. If a job remains pending, check that the worker is running, both containers use the same database and persistent storage/`APP_KEY`, and outbound DNS and HTTPS work from the container. A previously deployed image must be rebuilt and published to GHCR before `docker compose pull` can install these changes.

### Cron without Docker

Use the PHP CLI with the same extensions, database configuration, `.env`, `APP_KEY` or `storage/app.key`, and storage access as the web process. For example, as the web-service user, test and configure:

```sh
cd /srv/inklet && /usr/bin/php bin/maintenance.php
crontab -e
```

```cron
*/5 * * * * cd /srv/inklet && /usr/bin/php bin/maintenance.php >> /var/log/inklet-maintenance.log 2>&1
```

Verify the PHP and log paths and permissions on your host. This cron job can process the outbox instead of a supervised worker; for faster delivery use a supervised `php bin/mastodon-worker.php` process. Never schedule the infinite worker script itself in cron. Check the cron log and per-account error details if delivery fails.

## Implemented

- PDO access for SQLite and MariaDB/MySQL, with numbered, repeat-safe database migrations.
- Password-based login, CSRF checks on write forms, session ID rotation, configurable rolling login-failure limits, and administrator account controls.
- Self-service username, email, and password changes protected by the current password; administrators can create, edit, activate, suspend, reset, and delete accounts while preserving the last active administrator.
- Optional email confirmation, resend, password-reset links, SMTP test messages, and administrator account notifications.
- Optional self-hosted arithmetic CAPTCHA or server-verified Turnstile/hCaptcha checks, plus TOTP two-factor sign-in with one-time recovery codes; TOTP can be configured from **Einstellungen → Sicherheit**.
- Per-blog themes/colors, protected logo/cover/favicon/Open-Graph uploads and signatures; administrators can set a global logo and default Open-Graph image.
- Safe Markdown rendering supports HTTPS images, internal uploaded-media paths, and the limited `<img>`, `<sub>`, `<sup>`, and `<ins>` tags; other raw HTML is removed or escaped.
- Administrator service policies and trusted administrator-only CSS/head/footer code.
- Markdown posts, drafts, publishing, excerpts, tags, and scoped blog/post links.
- Public blog archives, search, tag filtering, RSS 2.0, and Atom 1.0 feeds.
- Encrypted Mastodon access-token storage, connection testing, instance character-limit checks, manual/automatic publishing, and a duplicate-safe retrying outbox worker.
- Mastodon OAuth account linking, multiple accounts per user with an administrator-configurable limit, and post media attachments (instance support varies).
- Content-security and browser security headers, AES-256-GCM helpers, and protected `APP_KEY` handling.
- Docker support with persistent storage.

Configure SMTP and a valid site URL before enabling email confirmation or password reset. SMTP and CAPTCHA test pages are available in the administrator settings. The self-hosted arithmetic CAPTCHA needs no external service but offers weaker bot resistance than Turnstile or hCaptcha. Verify external services on the target deployment before enabling public multi-user registration.

See [IMPLEMENTATION_STATUS.md](./IMPLEMENTATION_STATUS.md) for remaining work and validation limits, including legal pages, email-confirmed address changes, and live service/instance tests.
