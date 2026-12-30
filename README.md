<h1 align="center">
  <img src="public/assets/favicon.svg" alt="Inklet logo" height="80"><br>
  Inklet
</h1>

<p align="center"><strong>Your own privacy-focused blog - write and publish with ease.</strong></p>

<div align="center">

![Last push](https://mini-badges.rondev.de/github/RonDevHub/Inklet/push/*/*/en) ![GitHub stars](https://mini-badges.rondev.de/github/RonDevHub/Inklet/stars/*/*/en) ![Issues](https://mini-badges.rondev.de/github/RonDevHub/Inklet/issues/*/*/en) ![Language](https://mini-badges.rondev.de/forgejo/RonDevHub/Inklet/language/*/*/en) ![License](https://mini-badges.rondev.de/github/RonDevHub/Inklet/license/*/*/en) ![Release](https://mini-badges.rondev.de/github/RonDevHub/Inklet/release/*/*/en) ![Forks](https://mini-badges.rondev.de/github/RonDevHub/Inklet/forks/*/*/en) ![Size](https://mini-badges.rondev.de/github/RonDevHub/Inklet/size/*/*/en) ![Downloads](https://mini-badges.rondev.de/github/RonDevHub/Inklet/downloads/*/*/en) ![Watchers](https://mini-badges.rondev.de/github/RonDevHub/Inklet/watchers) ![Build status](https://ci.commitcloud.net/api/badges/25/status.svg)

![GHCR Downloads](https://ghcr-badge.elias.eu.org/shield/rondevhub/Inklet)

[![Buy me a coffee](https://mini-badges.rondev.de/icon/cuptogo/Buy_me_a_Coffee-c1d82f-222/for-the-badge "Buy me a coffee")](https://www.buymeacoffee.com/RonDev)
[![Ko-fi](https://mini-badges.rondev.de/icon/cuptogo/ko--fi.com-c1d82f-222/for-the-badge "Ko-fi")](https://ko-fi.com/U6U31EV2VS)
[![PayPal](https://mini-badges.rondev.de/icon/paypal/PayPal/for-the-badge "PayPal")](https://www.paypal.com/donate/?hosted_button_id=PWY939TPCQ3RA)

</div>

---

Inklet is a lightweight Markdown blogging platform. Host it yourself, keep control of your content, and publish directly from the editor-without relying on an external blogging service.

**Requirements:** PHP 8.2 or newer · SQLite or MariaDB/MySQL · Docker support

## Features

- **A comfortable writing experience:** Markdown editor with live preview, drafts, autosave, tags, footnotes, citations, and image uploads.
- **Your own design:** Blog themes, custom colors, logos, cover images, and optional custom CSS. The interface can follow your system's light or dark preference automatically.
- **Publish on your schedule:** Schedule posts and optionally cross-post to Mastodon or Bluesky, automatically or manually.
- **Keep social delivery in sync:** The background worker checks sent posts every 12 hours. From **Your posts**, request a check for all sent social posts in the active blog; missing posts can be sent again.
- **Find things quickly:** Full-text search, tags, RSS and Atom feeds, and paginated blog pages.
- **Keep your content portable:** Export posts to Inklet JSON or import from Inklet JSON and WriteFreely CSV.
- **Invite lightweight feedback:** Optionally enable anonymous, one-per-browser reactions on published posts. Visitors can change or remove their reaction; only totals are displayed. Anonymous reactions cannot prevent repeat participation by people who clear cookies or change networks.
- **Build a community:** Admin announcements, private messages, blog verification requests, and reader reports for posts.
- **Verified blog options:** Administrators can grant verified blogs extra social accounts, reactions, longer signatures, or custom CSS.
- **For individuals and teams:** User accounts, user management, multiple blogs per account, and independent social connections for each blog.
- **Embed your public pages:** Public site and blog pages can be embedded in other websites with an iframe.
- **Fast, stable visuals:** Images and SVG badges use themed loading placeholders and appear after they have loaded and decoded.
- **Security built in:** Password protection, two-factor authentication, protection against repeated login attempts, and optional CAPTCHA providers.
- **No external platform required:** SQLite works without a separate database server; MariaDB and MySQL are also supported.

## Install with Docker

Docker is the easiest option if your server has Docker Compose. The database, blog, and background worker are started together.

1. Download the project and open its folder on your server.
2. Copy `.env.example` to a file named `.env`.
3. Open `.env` in a text editor. Set unique, secure random values for `APP_KEY`, `SETUP_TOKEN`, `DB_PASSWORD`, and `MARIADB_ROOT_PASSWORD`. Do not reuse the same password. `SETUP_TOKEN` must be exactly 64 lowercase hexadecimal characters (`0-9` and `a-f`).
4. Set `APP_URL` to the address where your blog will be available, for example `https://blog.example.org`. You can keep the default for an initial local test.
5. Run Docker Compose from the project folder:

   ```sh
   docker compose up -d
   ```

6. Open your blog address. On the first visit, the one-time setup page will appear. Enter the `SETUP_TOKEN`, blog name, username, email address, and a secure password.

The default port is `8080`. Use HTTPS for a publicly accessible blog. Docker stores data in persistent volumes. **Do not run `docker compose down -v` if you want to keep your data**-that command also deletes the volumes.

## Install on shared hosting

First, check with your hosting provider that your plan supports **PHP 8.2 or newer** and the **PDO** extensions (`pdo_sqlite` or `pdo_mysql`), **mbstring, OpenSSL, cURL, DOM, and GD**. The web server must be able to use the project's `public` folder as its document root.

1. Upload an Inklet package that includes the `vendor` folder. A plain source-code archive may not include the PHP libraries Inklet needs. If your host provides Composer, ask them to install the libraries once.
2. Place the project in a private folder that is not directly accessible from the web. Configure your domain or subdomain to point to the project's `public` folder. If your host does not allow this, ask support how to safely use only `public` as the website folder.
3. Copy `.env.example` to `.env`. Set `APP_URL` to your public HTTPS address and provide a unique `SETUP_TOKEN` consisting of exactly 64 lowercase hexadecimal characters (`0-9` and `a-f`).
4. SQLite is enabled by default and does not require a separate database server. PHP must be able to write to the `storage` folder, and that folder must not be publicly accessible. If SQLite is unavailable, create a MariaDB/MySQL database in your hosting control panel and enter its details in `.env`:

   ```dotenv
   DB_CONNECTION=mysql
   DB_HOST=your-database-host
   DB_PORT=3306
   DB_NAME=your-database-name
   DB_USERNAME=your-database-user
   DB_PASSWORD=your-database-password
   ```

5. Visit your domain, complete the one-time setup, and create your blog and administrator account.

On a fresh shared-hosting installation, you can leave `APP_KEY` empty: Inklet creates it in the private `storage` folder. Back up this key together with your database. Without it, encrypted credentials cannot be recovered. The `SETUP_TOKEN` is no longer needed after setup and can be removed from `.env`.

### Anonymous post reactions

Reactions are disabled by default. Enable them per blog under **Blog & Design → Reading and editor**. On published public posts, a compact, theme-matched thumbs-up button opens the reaction picker directly below the article and before the blog signature. Visitors can choose one curated reaction per browser, change it, or choose the same reaction again to remove it. Nonzero totals refresh every five seconds while the page is visible; draft previews never show reaction controls. Inklet stores only the selected reaction and a keyed hash of a random first-party browser token; it does not store voter names or raw IP addresses. Request throttling uses an HMAC of the connecting IP address (`REMOTE_ADDR`) and never trusts forwarded-IP headers. This limits bursts but cannot prevent repeated anonymous participation by someone who clears cookies or changes networks.

### Announcements, messages, verification, and reports

Administrators can publish announcements for all visitors, either persistently or once per browser, and manage them later. The private message inbox handles conversations between users and administrators, including blog verification requests and their replies. New verification requests and post reports also trigger brief email notifications for administrators.

When verification is enabled, blog owners can request a review and explain why their blog should be verified. Administrators can approve or decline requests and optionally configure verified-blog benefits, such as additional Mastodon or Bluesky accounts, reactions, a higher signature limit, or custom CSS access. Disabling verification pauses badges and benefits without deleting existing approvals.

Readers can report posts for review. A connection can report the same post once per 24 hours, in addition to the general report rate limit and CAPTCHA check. Reports are handled in the administrator community workspace, where administrators can message the author or limit a post's reach without deleting it; the author can still edit it.

## After setup

- **Back up your data regularly.** Keep `.env`, the contents of `storage`, and your database in a safe place. For Docker, include the Compose volumes in your backups.
- **Use HTTPS.** This is especially important for passwords, Mastodon connections, and secure cookies.
- **Automatic publishing:** Docker starts the background worker automatically. On shared hosting, you can configure a trusted cron or monitoring service using the secret URL under **Administration → General → External Cronjob**. Treat that URL like a password.
- **Mastodon:** Connect an account under **Settings → Mastodon**. OAuth requires a public HTTPS address. Remote post checks need `read:statuses`; reconnect existing accounts after upgrading to grant this permission.
- **Bluesky:** Connect an account under **Settings → Bluesky** with an app password, not your main password. Choose whether posts are published automatically or queued for manual publishing. Administrators set the account limit; verified blogs can have a separate allowance.
- **Community tools:** Administrators can manage announcements, verification requests, reports, and messages from **Administration → Community workspace**.
- **Import and export:** Find these tools in the dashboard. Exports may include drafts, so do not share them publicly.

## For developers

Local development requires PHP 8.2+, Composer, and the PDO, DOM, mbstring, OpenSSL, and cURL extensions. Run `composer install`, then run the PHP tests with `composer test`. Run the JavaScript tests with:

```sh
node --test tests/editor.test.js tests/reading-progress.test.js tests/reactions.test.js
```

### Languages

Inklet defaults to English and selects a supported language from the browser's `Accept-Language` header on the first visit. Visitors can override it with the language selector; that choice is saved in the `inklet_language` cookie for one year. Add another language by creating `locales/<language-code>.php` (for example, `locales/fr.php`) and returning a `label` plus a `translations` map keyed by the English UI text. Untranslated entries fall back to English. Keep user-authored blog and message content out of language catalogs.
