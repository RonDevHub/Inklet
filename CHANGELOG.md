### Changelog

### Added
* Add animated, instance-themed error pages and blog-themed missing-post pages with accessible reduced-motion support.
* Add administrator-configurable multiple blogs per account, with a blog manager and independent Mastodon connections and limits for each blog.
* Add per-blog custom CSS, scoped to public blog content.
* Add administrator-managed privacy, imprint, and blogging-rules pages, with optional footer links and required registration consent when rules are configured.
* Add token-confirmed email-address changes for both account holders and administrators.

### Changed
* Use the local SF Pro font for the instance interface while preserving per-blog typography.
* Make the blog signature character limit configurable in Administration and allow sanitized block-level HTML in signatures.
* Keep existing account email addresses active until the new address confirms the change.

### Bugfix
* Preserve custom CSS classes in sanitized blog signatures.
