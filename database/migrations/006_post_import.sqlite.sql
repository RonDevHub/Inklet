CREATE TABLE IF NOT EXISTS imported_post_sources (
    blog_id INTEGER NOT NULL REFERENCES blogs(id) ON DELETE CASCADE,
    source_hash TEXT NOT NULL,
    post_id INTEGER NOT NULL REFERENCES posts(id) ON DELETE CASCADE,
    PRIMARY KEY(blog_id,source_hash),
    UNIQUE(post_id)
);
