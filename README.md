<h1 align="center">
  <img src="public/assets/favicon.svg" height="80"><br>
  Inklet
</h1>

<div align="center">

![Last Commit](https://mini-badges.rondev.de/forgejo/RonDevHub/Inklet/lastcommit/*/*/en) ![GitHub Repo stars](https://mini-badges.rondev.de/github/RonDevHub/Inklet/stars/*/*/en) ![Issues](https://mini-badges.rondev.de/github/RonDevHub/Inklet/issues/*/*/en) ![GitHub Repo language](https://mini-badges.rondev.de/forgejo/RonDevHub/Inklet/language/*/*/en) ![GitHub Repo license](https://mini-badges.rondev.de/github/RonDevHub/Inklet/license/*/*/en) ![GitHub Repo release](https://mini-badges.rondev.de/github/RonDevHub/Inklet/release/*/*/en) ![GitHub Repo release](https://mini-badges.rondev.de/github/RonDevHub/Inklet/forks/*/*/en) ![GitHub Repo downlods](https://mini-badges.rondev.de/github/RonDevHub/Inklet/downloads/*/*/en) ![GitHub Repo stars](https://mini-badges.rondev.de/github/RonDevHub/Inklet/watchers) ![status-badge](https://ci.commitcloud.net/api/badges/25/status.svg) 

![GHCR Pulls](https://ghcr-badge.elias.eu.org/shield/rondevhub/Inklet)

[![Buy me a coffee](https://mini-badges.rondev.de/icon/cuptogo/Buy_me_a_Coffee-c1d82f-222/for-the-badge "Buy me a coffee")](https://www.buymeacoffee.com/RonDev)
[![Buy me a coffee](https://mini-badges.rondev.de/icon/cuptogo/ko--fi.com-c1d82f-222/for-the-badge "Buy me a coffee")](https://ko-fi.com/U6U31EV2VS)
[![Pizza Power](https://mini-badges.rondev.de/icon/paypal/PayPal/for-the-badge "Pizza Power")](https://www.paypal.com/donate/?hosted_button_id=PWY939TPCQ3RA)
</div>
<hr>

Inklet is a minimal, privacy-focused Markdown blogging platform for PHP 8.2+, PDO, SQLite, and MariaDB/MySQL. The web server document root must be `public/`.

## Local installation (SQLite)

1. Install PHP 8.2+ with `pdo_sqlite`, `mbstring`, `openssl`, `curl`, and `dom`, plus Composer.
2. Run `composer install --no-dev --optimize-autoloader`.
3. Copy `.env.example` to `.env` and set `SETUP_TOKEN` to a unique 64-character value generated with `openssl rand -hex 32`. `APP_KEY` may remain empty on a fresh install: Inklet creates a cryptographically random key in the private `storage/app.key` file. Back up this file together with the database; it cannot be regenerated for an existing installation. A non-empty invalid `APP_KEY` is rejected.
4. Point the web server at `public/`. For local development:
   `php -S 127.0.0.1:8080 -t public public/index.php`
5. Open the site and enter the configured `SETUP_TOKEN` in the one-time setup form along with the blog name, username, email, and password. Inklet automatically applies pending migrations, logs in the new administrator, and cannot reopen setup afterward.
6. Run the PHP regression checks with `composer test` and the JavaScript tests with `node --test tests/editor.test.js tests/reading-progress.test.js`.

The CI job also runs the MariaDB migration checks. To run them locally, set `MYSQL_TEST_HOST`, `MYSQL_TEST_PORT`, `MYSQL_TEST_USER`, and `MYSQL_TEST_PASSWORD`, then run `php tests/mysql-migrations.php`. The account must be allowed to create and drop databases; the test uses a newly generated, isolated schema and removes it afterward.

No CLI database setup is required for normal first launch. Optional CLI alternatives are `php bin/migrate.php` for manual migrations and `php bin/create-admin.php admin@example.org 'Ein-langes-sicheres-Passwort'` for administrator creation.

The first-run form requires the secret `SETUP_TOKEN`; never share it or send it over an unencrypted connection. Keep a new instance private until setup is complete, then rotate or remove the token from the environment. The token is only needed for initial setup.

For existing installations, keep the same `APP_KEY` configured or preserve `storage/app.key`. Inklet refuses startup rather than generating a replacement key if an administrator or prior installation data already exists.

## Docker

Copy `.env.example` to `.env` and set unique values for `APP_KEY`, `SETUP_TOKEN` (`openssl rand -hex 32`), `DB_PASSWORD`, and `MARIADB_ROOT_PASSWORD` (use a different password for the database user and root). Then start the stack:

```sh
docker compose pull
docker compose up -d
```

Compose pulls `ghcr.io/rondevhub/inklet:latest` and starts MariaDB 11.4 with persistent named database and application-storage volumes. The app waits for MariaDB, applies pending migrations at container startup, and listens on the port configured by `INKLET_PORT` (8080 by default). Open the corresponding local address to complete the one-time form with the setup token, blog name, username, email, and password. The application key, storage, and database persist in Docker volumes scoped to the Compose project. Do not use `docker compose down -v` if you want to keep them.

To run multiple independent blogs on the same Docker host, use a separate deployment directory, `.env` file, and Compose project name for each stack. Give each instance its own `APP_KEY`, database credentials, `APP_URL`, `INKLET_COOKIE_PREFIX`, and `INKLET_PORT`; use a different project name so its database and storage volumes are isolated. For example, from each stack's directory, start one with `docker compose -p inklet-one up -d` and the other with `docker compose -p inklet-two up -d`, setting distinct ports and cookie prefixes in each `.env`. Use the same `-p` value for later Compose commands for that stack. Keep the existing project name when updating an installation so Compose continues using its existing volumes; changing the project name requires backing up or migrating its data volumes. The cookie prefix prevents session, remember-me, and Under Attack cookies from colliding when a proxy or browser shares a parent-domain cookie scope. Inklet does not set a cookie `Domain`; keep cookies host-only where possible. Changing a cookie prefix signs users out once, so keep it stable after deployment.

The Compose stack also runs a background worker that publishes due scheduled posts and delivers queued Mastodon posts every 20 seconds. For a non-Docker installation, run `php bin/mastodon-worker.php` as a supervised long-running process, or schedule `php bin/maintenance.php` to process both periodically.

Set **Administration → General → Public page address** to your externally reachable HTTPS origin, for example `https://blog.example.org`. This trusted setting takes precedence over `APP_URL` for blog links, OAuth, mail, feeds, and the worker; HTTP is accepted only for local testing. `SESSION_SECURE_COOKIE=auto` enables Secure cookies when `APP_URL` is HTTPS; set it to `true` when TLS is terminated by a reverse proxy but `APP_URL` is not HTTPS. Use `false` only for local HTTP development. Do not rely on untrusted forwarded host headers.

To enable trending and search for GIFs and stickers in the editor, add a KLIPY API key under **Administration → General Settings**. Inklet encrypts the key at rest and only displays the picker after a key has been configured. The editor browser calls KLIPY directly, so the key is visible to signed-in editors; allow browser HTTPS requests to `api.klipy.com`.

In **single-user** mode, the first account's blog is served at this public address directly. Existing post URLs remain under `/blog/{blog-slug}/{post-slug}`.

To connect Mastodon, sign in and open **Settings → Mastodon**. Start the OAuth flow for your HTTPS instance, or add a personal access token with account-read and status-write permissions. Multiple accounts are supported up to the administrator-configured per-user limit. You can manually queue published posts from the dashboard or enable automatic queueing per account. Tokens are encrypted with `APP_KEY`.

The application and worker need DNS and direct outbound HTTPS access on port 443 to the Mastodon instance. Inklet validates and pins public DNS addresses, trying the available IPv4 and IPv6 addresses; private addresses, redirects, and HTTP proxies are not used.

## Import and export

Use **Dashboard → Importing and exporting posts** to download an Inklet JSON export containing posts, drafts, tags, and attached or locally referenced blog media. Keep it private: it includes drafts. Blog design settings and externally hosted images are not exported. Import an Inklet JSON export or WriteFreely CSV (`id,slug,blog,url,created,title,body`); repeated imports skip already imported source IDs without overwriting existing posts, including posts imported before this change. Imports do not trigger Mastodon publishing. CSV records with a blog and slug are treated as published; those without are imported as drafts. CSV does not record private-collection visibility, so review the file and publication consequences first.

For WriteFreely, the first line of `body` becomes the title with Markdown formatting removed, even when the CSV `title` is populated. The remaining lines keep their Markdown; literal `\n`, literal `\r\n`, and actual line breaks are read as newlines. If the first line is empty, the CSV title or a generated title is used. If no content remains after the first line, the complete body is retained to avoid importing an empty post. CSV slugs are used when present, normalized to Inklet's slug format and suffixed on collisions. Saving a post without changing its title preserves its slug. External images remain external links.

The maximum import/export file size is 50 MiB, and PHP's upload limits also apply. The Docker image sets `upload_max_filesize=50M` and `post_max_size=52M`; standalone installations may need matching PHP settings.

## Database and maintenance

SQLite is the default for standalone installations. For MariaDB/MySQL, set `DB_CONNECTION=mysql` and configure `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USERNAME`, and `DB_PASSWORD`; then run `php bin/migrate.php`. Docker Compose configures MariaDB automatically.

Maintenance publishes due scheduled posts and processes up to 20 queued Mastodon jobs per run. The Docker worker runs the scheduler and outbox every 20 seconds; scheduled times are interpreted in the editor's browser time zone and stored as absolute timestamps, so the container's system time zone does not change the publish time. Maintenance also cleans expired records and can delete inactive non-admin users if that administrator setting is enabled. Ensure `storage/` is writable by PHP and not exposed publicly. For production, serve HTTPS and use `SESSION_SECURE_COOKIE=auto` or `true`.

### External cron service

The secret URL under **Administration → General → External Cronjob** runs the same maintenance using an HTTP GET. Configure a trusted cron provider to call it, for example every five minutes. The last five authenticated HTTP calls and their results are shown there; CLI runs are not listed. A failed maintenance run returns HTTP 500 and details are written to the server log. Mastodon delivery failures remain visible in the Mastodon outbox.

The URL is a credential: anyone who knows it can run maintenance, including configured inactive-user deletion. Use HTTPS, do not publish or share the URL, and restrict access to provider, proxy and web-server logs because request URLs may be recorded. Set the public site URL in administration before copying the link. Concurrent maintenance runs using the same storage directory are prevented by a lock.

### Cron with Docker Compose

The `inklet-worker` service already handles scheduled posts and Mastodon every 20 seconds; do not start a second long-running worker from cron. After deploying the current Compose file and image, check `docker compose ps` and `docker compose logs --tail=100 inklet-worker` in the Compose directory. The host cron user needs permission to use Docker and write the chosen log file. Replace the example paths with absolute paths and first test the one-shot command manually:

```sh
cd /srv/inklet && docker compose exec -T -u www-data inklet php bin/maintenance.php
crontab -e
```

For example, add this line to run maintenance every five minutes (the application container must be running):

```cron
*/5 * * * * cd /srv/inklet && /usr/bin/docker compose exec -T -u www-data inklet php bin/maintenance.php >> /var/log/inklet-maintenance.log 2>&1
```

Check the log and **Settings → Mastodon → Recent Publications** or the per-account dashboard status for errors. `pending` means queued, not sent; `retry` includes the latest error and is retried with backoff, while `failed` can be manually requeued. If a job remains pending, check that the worker is running, both containers use the same database and persistent storage/`APP_KEY`, and outbound DNS and HTTPS work from the container. A previously deployed image must be rebuilt and published to GHCR before `docker compose pull` can install these changes.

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

- PDO access for SQLite and MariaDB/MySQL, with numbered, repeat-safe database migrations. Search uses SQLite FTS5 or MariaDB FULLTEXT indexes without external services; word-prefix searches can cover all blogs or stay scoped to the current blog, and the dashboard searches the signed-in author's posts. MariaDB's token-length limits are handled with a fallback for short and oversized words.
- Password-based login, CSRF checks on write forms, session ID rotation, configurable rolling login-failure limits, and administrator account controls.
- Self-service username, email, and password changes protected by the current password; administrators can create, edit, activate, suspend, reset, and delete accounts while preserving the last active administrator.
- Optional email confirmation, resend, password-reset links, SMTP test messages, and administrator account notifications.
- Optional self-hosted arithmetic CAPTCHA, self-hosted [Cap](https://trycap.dev/de/) integration, or server-verified Turnstile/hCaptcha checks, plus TOTP two-factor sign-in with one-time recovery codes; TOTP can be configured from **Settings → Security**. Enable Cap's **Serve widget files from this server** setting so the widget, WebAssembly, challenges, and token verification all use your Cap instance.
- Optional Under Attack mode gates dynamic pages with the configured CAPTCHA and grants a signed, HttpOnly verification cookie for a selectable duration (24 hours by default); feeds, the web app manifest, the maintenance cron route, and static assets are exempt.
- Per-blog themes/colors, protected logo/cover/favicon/Open-Graph uploads and Markdown-formatted signatures; administrators can set a global logo and default Open-Graph image.
- Safe Markdown rendering supports links, emphasis, underlining, strikethrough, automatically linked inline hashtags, numbered footnotes with return links, and source citations with an automatically generated bibliography (including sources without in-text citations). It also supports HTTPS images, uploaded-media paths, and public static images under `/image/`; blog owners can optionally show footnotes as side notes on wide screens. Inline hashtags are also assigned to their posts and become available as previously used tags. The limited `<img>`, `<sub>`, `<sup>`, and `<ins>` tags are supported while other raw HTML is removed or escaped.
- Public homepages, blogs, and posts include canonical URLs, search/social preview metadata, and structured data; article images and configured blog/site images are used for share cards, with a branded fallback. `robots.txt` and `sitemap.xml` expose public content to crawlers.
- Public sites and blogs provide installable standalone web app manifests with 192px and 512px icons based on the Inklet favicon, plus the blog's custom favicon when configured. Offline caching is not enabled.
- Administrator service policies and trusted administrator-only CSS/head/footer code.
- A full-page Markdown editor with light/dark themes, writing/preview modes, an unobtrusive live word counter and optional per-post word goal configured in **Blog Design**, tag suggestions, drafts, publishing, and future publication scheduling in the local time zone. Dashboard daily writing activity measures the net increase in all published words since the start of the blog's local day; adding and later removing words cancels out, and the displayed value never goes below zero. The first heading from `#` to `####` becomes the title; `<!--more-->` in the text controls the overview. Existing separate titles and excerpts remain available in post options.
- Optional private, cryptographically random links let authors share unpublished drafts for proofreading without listing them publicly. Links can be revoked or regenerated, are stored as hashes, and stop working when the draft is published.
- Public blog archives paginated at 10 published posts per page with estimated reading times and an article reading-progress indicator, plus indexed full-text search, tag filtering, RSS 2.0, and Atom 1.0 feeds.
- Encrypted Mastodon access-token storage, connection testing, instance character-limit checks, manual/automatic publishing, and a duplicate-safe retrying outbox worker.
- Mastodon OAuth account linking, multiple accounts per user with an administrator-configurable limit, and post media attachments (instance support varies).
- Content-security and browser security headers, AES-256-GCM helpers, and protected `APP_KEY` handling.
- Docker support with persistent storage.

Configure SMTP and a valid site URL before enabling email confirmation or password reset. SMTP and CAPTCHA test pages are available in the administrator settings. The self-hosted arithmetic CAPTCHA needs no external service but offers weaker bot resistance than specialized providers. Cap can be self-hosted; configure its HTTPS instance endpoint and site credentials in administrator settings, and enable its widget asset server. Verify external services on the target deployment before enabling public multi-user registration.