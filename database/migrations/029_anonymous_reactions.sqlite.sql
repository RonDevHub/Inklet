CREATE TABLE blog_reaction_settings (
    blog_id INTEGER PRIMARY KEY REFERENCES blogs(id) ON DELETE CASCADE,
    enabled INTEGER NOT NULL DEFAULT 0 CHECK(enabled IN (0,1))
);

CREATE TABLE post_reactions (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    post_id INTEGER NOT NULL REFERENCES posts(id) ON DELETE CASCADE,
    visitor_hash TEXT NOT NULL,
    reaction TEXT NOT NULL CHECK(reaction IN ('love','insightful','thoughtful','celebrate','thanks')),
    created_at INTEGER NOT NULL,
    updated_at INTEGER NOT NULL,
    UNIQUE(post_id,visitor_hash)
);
CREATE INDEX idx_post_reactions_post ON post_reactions(post_id,reaction);

CREATE TABLE reaction_rate_limits (
    address_hash TEXT NOT NULL,
    window_start INTEGER NOT NULL,
    request_count INTEGER NOT NULL,
    PRIMARY KEY(address_hash,window_start)
);
