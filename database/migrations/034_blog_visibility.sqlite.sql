ALTER TABLE blogs
    ADD COLUMN visibility TEXT NOT NULL DEFAULT 'unlisted'
        CHECK (visibility IN ('unlisted','public','private','password'));

ALTER TABLE blogs
    ADD COLUMN visibility_password_hash TEXT;

CREATE INDEX idx_blogs_visibility ON blogs(visibility);

CREATE TABLE blog_password_attempts (
    blog_id INTEGER NOT NULL REFERENCES blogs(id) ON DELETE CASCADE,
    address_hash TEXT NOT NULL,
    window_start INTEGER NOT NULL,
    request_count INTEGER NOT NULL,
    PRIMARY KEY(blog_id,address_hash,window_start)
);
CREATE INDEX idx_blog_password_attempts_window ON blog_password_attempts(window_start);
