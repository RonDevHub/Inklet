CREATE TABLE IF NOT EXISTS bluesky_accounts (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    blog_id INTEGER NOT NULL REFERENCES blogs(id) ON DELETE CASCADE,
    service_url TEXT NOT NULL,
    account_handle TEXT NOT NULL,
    account_did TEXT NOT NULL,
    app_password_encrypted TEXT NOT NULL,
    status_template TEXT NOT NULL DEFAULT '{title} {url}',
    auto_publish INTEGER NOT NULL DEFAULT 0,
    created_at INTEGER NOT NULL,
    updated_at INTEGER NOT NULL,
    UNIQUE(blog_id,service_url,account_handle)
);
CREATE INDEX IF NOT EXISTS idx_bluesky_accounts_blog ON bluesky_accounts(blog_id);

CREATE TABLE IF NOT EXISTS bluesky_account_outbox (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    post_id INTEGER NOT NULL REFERENCES posts(id) ON DELETE CASCADE,
    account_id INTEGER NOT NULL REFERENCES bluesky_accounts(id) ON DELETE CASCADE,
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
CREATE INDEX IF NOT EXISTS idx_bluesky_account_outbox_status ON bluesky_account_outbox(status,updated_at);
CREATE INDEX IF NOT EXISTS idx_bluesky_account_outbox_account ON bluesky_account_outbox(account_id,status);
