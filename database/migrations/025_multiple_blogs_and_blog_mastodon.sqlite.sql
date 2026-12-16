-- inklet:foreign-keys-off
CREATE TABLE blogs_new (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    title TEXT NOT NULL,
    description TEXT,
    slug TEXT NOT NULL UNIQUE,
    timezone TEXT NOT NULL DEFAULT 'UTC',
    theme TEXT NOT NULL DEFAULT 'paper',
    accent_color TEXT,
    background_color TEXT,
    text_color TEXT,
    custom_css TEXT,
    header_code TEXT,
    footer_code TEXT,
    created_at INTEGER NOT NULL,
    visual_theme TEXT NOT NULL DEFAULT 'paper',
    title_font TEXT NOT NULL DEFAULT 'system',
    article_font TEXT NOT NULL DEFAULT 'system',
    code_font TEXT NOT NULL DEFAULT 'system'
);

INSERT INTO blogs_new (
    id,user_id,title,description,slug,timezone,theme,accent_color,background_color,
    text_color,custom_css,header_code,footer_code,created_at,visual_theme,title_font,
    article_font,code_font
)
SELECT
    id,user_id,title,description,slug,timezone,theme,accent_color,background_color,
    text_color,custom_css,header_code,footer_code,created_at,visual_theme,title_font,
    article_font,code_font
FROM blogs;

DROP TABLE blogs;
ALTER TABLE blogs_new RENAME TO blogs;
CREATE INDEX idx_blogs_user ON blogs(user_id);

DELETE FROM mastodon_account_outbox
WHERE account_id IN (
    SELECT id FROM mastodon_accounts
    WHERE user_id NOT IN (SELECT user_id FROM blogs)
);
DELETE FROM mastodon_accounts
WHERE user_id NOT IN (SELECT user_id FROM blogs);

CREATE TABLE mastodon_accounts_new (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    blog_id INTEGER NOT NULL REFERENCES blogs(id) ON DELETE CASCADE,
    instance_url TEXT NOT NULL,
    account_handle TEXT NOT NULL,
    access_token_encrypted TEXT NOT NULL,
    status_template TEXT NOT NULL DEFAULT '{title} {url}',
    auto_publish INTEGER NOT NULL DEFAULT 0,
    created_at INTEGER NOT NULL,
    updated_at INTEGER NOT NULL,
    UNIQUE(blog_id,instance_url,account_handle)
);

INSERT INTO mastodon_accounts_new (
    id,user_id,blog_id,instance_url,account_handle,access_token_encrypted,
    status_template,auto_publish,created_at,updated_at
)
SELECT
    a.id,a.user_id,b.id,a.instance_url,a.account_handle,a.access_token_encrypted,
    a.status_template,a.auto_publish,a.created_at,a.updated_at
FROM mastodon_accounts a
JOIN blogs b ON b.user_id=a.user_id;

DROP TABLE mastodon_accounts;
ALTER TABLE mastodon_accounts_new RENAME TO mastodon_accounts;
CREATE INDEX idx_mastodon_accounts_blog ON mastodon_accounts(blog_id);

CREATE TRIGGER mastodon_accounts_blog_required_insert
BEFORE INSERT ON mastodon_accounts
WHEN NEW.blog_id IS NULL
BEGIN
    SELECT RAISE(ABORT, 'mastodon account requires a blog');
END;

CREATE TRIGGER mastodon_accounts_blog_required_update
BEFORE UPDATE OF blog_id ON mastodon_accounts
WHEN NEW.blog_id IS NULL
BEGIN
    SELECT RAISE(ABORT, 'mastodon account requires a blog');
END;
