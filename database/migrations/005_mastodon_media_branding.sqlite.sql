CREATE TABLE IF NOT EXISTS blog_metadata (
    blog_id INTEGER PRIMARY KEY REFERENCES blogs(id) ON DELETE CASCADE,
    signature TEXT
);

CREATE TABLE IF NOT EXISTS mastodon_accounts (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    instance_url TEXT NOT NULL,
    account_handle TEXT NOT NULL,
    access_token_encrypted TEXT NOT NULL,
    status_template TEXT NOT NULL DEFAULT '{title} {url}',
    auto_publish INTEGER NOT NULL DEFAULT 0,
    created_at INTEGER NOT NULL,
    updated_at INTEGER NOT NULL,
    UNIQUE(user_id,instance_url,account_handle)
);
INSERT OR IGNORE INTO mastodon_accounts(user_id,instance_url,account_handle,access_token_encrypted,status_template,auto_publish,created_at,updated_at)
SELECT user_id,instance_url,'legacy-' || user_id,access_token_encrypted,status_template,auto_publish,updated_at,updated_at
FROM mastodon_connections;

CREATE TABLE IF NOT EXISTS mastodon_account_outbox (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    post_id INTEGER NOT NULL REFERENCES posts(id) ON DELETE CASCADE,
    account_id INTEGER NOT NULL REFERENCES mastodon_accounts(id) ON DELETE CASCADE,
    event_key TEXT NOT NULL,
    status TEXT NOT NULL DEFAULT 'pending',
    attempts INTEGER NOT NULL DEFAULT 0,
    remote_status_id TEXT,
    published_at INTEGER,
    last_error TEXT,
    created_at INTEGER NOT NULL,
    updated_at INTEGER NOT NULL,
    UNIQUE(post_id,account_id,event_key)
);
INSERT OR IGNORE INTO mastodon_account_outbox(id,post_id,account_id,event_key,status,attempts,remote_status_id,published_at,last_error,created_at,updated_at)
SELECT o.id,o.post_id,a.id,o.event_key,o.status,o.attempts,o.remote_status_id,o.published_at,o.last_error,o.created_at,o.updated_at
FROM mastodon_outbox o
JOIN posts p ON p.id=o.post_id
JOIN blogs b ON b.id=p.blog_id
JOIN mastodon_accounts a ON a.user_id=b.user_id;
CREATE INDEX IF NOT EXISTS idx_mastodon_account_outbox_status ON mastodon_account_outbox(status,updated_at);
CREATE INDEX IF NOT EXISTS idx_mastodon_account_outbox_account ON mastodon_account_outbox(account_id,status);

CREATE TABLE IF NOT EXISTS media_assets (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    blog_id INTEGER NOT NULL REFERENCES blogs(id) ON DELETE CASCADE,
    filename TEXT NOT NULL UNIQUE,
    mime_type TEXT NOT NULL,
    size_bytes INTEGER NOT NULL,
    width INTEGER,
    height INTEGER,
    created_at INTEGER NOT NULL
);
CREATE TABLE IF NOT EXISTS post_media (
    post_id INTEGER NOT NULL REFERENCES posts(id) ON DELETE CASCADE,
    media_id INTEGER NOT NULL REFERENCES media_assets(id) ON DELETE CASCADE,
    position INTEGER NOT NULL DEFAULT 0,
    PRIMARY KEY(post_id,media_id)
);
CREATE INDEX IF NOT EXISTS idx_post_media_post ON post_media(post_id,position);

CREATE TABLE IF NOT EXISTS site_assets (
    kind TEXT PRIMARY KEY,
    filename TEXT NOT NULL UNIQUE,
    mime_type TEXT NOT NULL,
    size_bytes INTEGER NOT NULL,
    width INTEGER NOT NULL,
    height INTEGER NOT NULL,
    updated_at INTEGER NOT NULL
);
