### Changelog

### Added
* Add optional anonymous reactions on public published posts, with per-blog controls, change/remove support, aggregate-only counts, privacy-preserving visitor hashes, and rate limiting.
* Add per-blog Bluesky connections with app-password verification, automatic publishing, manual queueing, account limits, and Bluesky image attachments.
* Show connected Mastodon and Bluesky accounts in the dashboard with profile links, optional avatars, and links to successfully published posts.
* Add account-specific manual publishing buttons with account names and available profile images; refresh profile pictures during maintenance.
* Refresh dashboard and public blog post lists periodically with AJAX, and show action notifications in a dismissible stacked toast region.
* Hide the active-blog switcher for single-blog accounts and show Mastodon and Bluesky accounts together in a branded, avatar-forward responsive grid.
* Separate account settings from per-blog settings, with dedicated navigation for profile/blog/security and blog design/Mastodon/Bluesky.
* Add a dashboard shortcut to the selected blog's settings.
* Add animated, instance-themed error pages and blog-themed missing-post pages with accessible reduced-motion support.
* Add administrator-configurable multiple blogs per account, with a blog manager and independent Mastodon connections and limits for each blog.
* Add per-blog custom CSS, scoped to public blog content.
* Add administrator-managed privacy, imprint, and blogging-rules pages, with optional footer links and required registration consent when rules are configured.
* Add token-confirmed email-address changes for both account holders and administrators.
* Add administrator announcements, private community messaging, blog verification requests with an SVG badge, and private post reports.
* Let administrators configure optional social-account limits and reactions for verified blogs.

### Changed
* Use the local SF Pro font for the instance interface while preserving per-blog typography.
* Make the blog signature character limit configurable in Administration and allow sanitized block-level HTML in signatures.
* Keep existing account email addresses active until the new address confirms the change.
* Present post reactions as a compact, theme-matched picker immediately below each article.
* Refresh public reaction totals live and place the blog signature after the reaction controls.
* Add reversible post/blog reach restrictions for moderation reports, with themed 404 pages while authors retain edit access.
* Temporarily deactivate verified badges and benefits when verification requests are paused, preserving approvals for later reactivation.
* Allow admins to edit and permanently delete announcements, revoke blog verification, and manage community items in a more compact layout.
* Replace the generic verification checkmark with a writing-themed badge and show it beside verified blog names in the instance feed.
* Redesign the verification badge as a crisp book-and-pen seal, place it beside the public blog title, and tighten spacing between private messages.
* Compact announcement cards and align their actions horizontally; let admins configure verified-blog signature limits and custom CSS access.
* Replace the header Messages label with an envelope icon and a live unread-count badge.
* Cache and compress static assets, and prioritize visible logos with reserved image dimensions to reduce reload flicker and layout shifts.
* Show themed image skeletons until images finish loading and decoding, including dynamically added editor previews.

### Bugfix
* Add AT Protocol link facets so URLs in Bluesky posts are clickable.
* Process queued Bluesky posts in the persistent Docker publishing worker as well as Mastodon posts.
* Check sent Mastodon and Bluesky posts every 12 hours and allow a manual all-post check from the dashboard, with retry actions for posts that are no longer available.
* Keep the last-administrator account-deletion warning inline instead of showing it as a toast on every settings visit.
* Preserve custom CSS classes in sanitized blog signatures.