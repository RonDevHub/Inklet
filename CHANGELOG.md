### Changelog

## Unreleased

### Added
- Add a KLIPY editor picker with trending and search for GIFs and stickers, direct browser API requests, an encrypted administrator API key, and Markdown insertion at the cursor.
- Add page-specific Open Graph and Twitter previews with article images and a branded fallback, Blog/BlogPosting structured data, and public sitemap and robots endpoints.
- Add installable standalone web app manifests with favicon-based 192px and 512px icons and per-blog custom favicons.
- Add an optional Under Attack mode that gates dynamic pages with the configured CAPTCHA and remembers verified visitors for a selectable cookie lifetime.
- Schedule posts to publish at a future date and time, and avoid automatically re-queuing previously published posts to Mastodon.
- Add self-hosted Cap bot protection with an admin-configurable instance endpoint and server-side token verification.
- Support inline formatting in blog descriptions (bold, italic, underline, and strikethrough), automatic Mastodon and Bluesky profile links, and `[post=slug]` links to published posts in the same blog.
- Count public post views, show totals in the dashboard, and allow blog owners to enable public view counts beside the publication date.
- Filter dashboard posts by draft or published status, sort by views, and delete multiple selected posts with confirmation using a selection-only trash icon.

### Changed
- Show the editor's light/dark theme and writing/preview controls as single icon toggles.
- Move hashtag input and suggestions into a dedicated icon menu beside the writing/preview control.
- Upload media immediately from the paperclip menu, show working media links and previews, and allow immediate deletion with a trash badge.
- Support validated image dimensions in Markdown with width, height, and percentage sizing syntax.
- Apply Markdown image sizing to external HTTPS image URLs as well as local media.
- Convert JPEG and PNG uploads to WebP when supported, preserve GIF animation as animated WebP when possible, and show upload/conversion progress.
- Put save-draft and publish actions beside the editor menu with icons, place the last-save time below the draft button, and add a dashboard close icon after Publish.
- In single-user mode, serve the first account's blog at the public page address while keeping existing post URLs.
- Keep Blog Design checkboxes inline with their descriptions.
- Link the header logo and blog name to the current blog homepage when browsing its posts.
- Apply selected theme palettes unless a color has been explicitly customized.
