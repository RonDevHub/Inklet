CREATE TABLE IF NOT EXISTS maintenance_calls (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    called_at INTEGER NOT NULL,
    status TEXT NOT NULL,
    mastodon_sent INTEGER NULL
);
