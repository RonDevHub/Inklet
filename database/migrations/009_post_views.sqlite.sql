CREATE TABLE IF NOT EXISTS post_view_counts (
    post_id INTEGER PRIMARY KEY REFERENCES posts(id) ON DELETE CASCADE,
    view_count INTEGER NOT NULL DEFAULT 0 CHECK (view_count >= 0)
);

CREATE TABLE IF NOT EXISTS blog_view_settings (
    blog_id INTEGER PRIMARY KEY REFERENCES blogs(id) ON DELETE CASCADE,
    show_view_count INTEGER NOT NULL DEFAULT 0
);
