### Changelog

### Added
- Added Markdown source citations with numbered in-text references and an automatically generated bibliography that includes uncited sources.
- Added local full-text search with SQLite FTS5 and MariaDB FULLTEXT indexes, including a dashboard search and blog-scoped public search.
- Added clickable Markdown task-list checkboxes; checked tasks are crossed out, and Enter continues lists while exiting on an empty item.
- Added a subtle live editor word counter and an optional per-post word goal in Blog Design settings.
- Added automatic saving every two minutes for changed drafts; published and scheduled posts are excluded.

### Changed
- Redesigned the dashboard post overview with clearer metadata, publishing actions, and responsive post cards; dashboard filters, search, and pagination now update without a full-page reload.
- Refined the editor with a compact responsive toolbar and a calmer, readable writing surface while preserving its:
- Restored the editor writing area to full viewport width and added a collapsible tools area that starts closed on phones and opens as a compact horizontal toolbar.
- Updated the editor's "Last saved" timestamp immediately after a successful automatic draft save.


### Bugfix
- Ensured editor autosave updates are loaded by cache-busting the editor script when it changes.
- Fixed autosave requests targeting a 404 by sending them to the current editor URL instead of reading the form's potentially shadowed `action` property.
- Kept automatic-save errors clear while preserving the local recovery copy.
- Fixed daily writing statistics to track net published-word growth, so later deletions cancel earlier additions instead of leaving inflated totals.

