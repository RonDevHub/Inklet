ALTER TABLE blogs ADD COLUMN verified_at INTEGER;
ALTER TABLE blogs ADD COLUMN verified_by INTEGER REFERENCES users(id) ON DELETE SET NULL;

CREATE TABLE community_announcements (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    title TEXT NOT NULL,
    body_markdown TEXT NOT NULL,
    display_mode TEXT NOT NULL CHECK(display_mode IN ('persistent','once')),
    status TEXT NOT NULL DEFAULT 'published' CHECK(status IN ('published','archived')),
    published_at INTEGER NOT NULL,
    expires_at INTEGER,
    created_by INTEGER REFERENCES users(id) ON DELETE SET NULL,
    created_at INTEGER NOT NULL
);
CREATE INDEX idx_community_announcements_active
    ON community_announcements(status,published_at,expires_at);

CREATE TABLE community_threads (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    owner_user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    blog_id INTEGER REFERENCES blogs(id) ON DELETE SET NULL,
    kind TEXT NOT NULL CHECK(kind IN ('verification','report_author_contact')),
    subject TEXT NOT NULL,
    status TEXT NOT NULL DEFAULT 'open' CHECK(status IN ('open','closed')),
    admin_unread INTEGER NOT NULL DEFAULT 1 CHECK(admin_unread IN (0,1)),
    user_unread INTEGER NOT NULL DEFAULT 0 CHECK(user_unread IN (0,1)),
    source_report_id INTEGER,
    created_at INTEGER NOT NULL,
    updated_at INTEGER NOT NULL
);
CREATE INDEX idx_community_threads_owner ON community_threads(owner_user_id,updated_at);
CREATE INDEX idx_community_threads_admin ON community_threads(admin_unread,status,updated_at);

CREATE TABLE community_messages (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    thread_id INTEGER NOT NULL REFERENCES community_threads(id) ON DELETE CASCADE,
    sender_user_id INTEGER REFERENCES users(id) ON DELETE SET NULL,
    body_markdown TEXT NOT NULL,
    created_at INTEGER NOT NULL
);
CREATE INDEX idx_community_messages_thread ON community_messages(thread_id,created_at,id);

CREATE TABLE blog_verification_requests (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    blog_id INTEGER NOT NULL REFERENCES blogs(id) ON DELETE CASCADE,
    user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    thread_id INTEGER NOT NULL UNIQUE REFERENCES community_threads(id) ON DELETE CASCADE,
    reason TEXT NOT NULL,
    status TEXT NOT NULL DEFAULT 'pending'
        CHECK(status IN ('pending','needs_info','approved','rejected','withdrawn')),
    reviewed_by INTEGER REFERENCES users(id) ON DELETE SET NULL,
    reviewed_at INTEGER,
    decision_note TEXT,
    created_at INTEGER NOT NULL,
    updated_at INTEGER NOT NULL
);
CREATE INDEX idx_blog_verification_queue ON blog_verification_requests(status,created_at);
CREATE INDEX idx_blog_verification_blog ON blog_verification_requests(blog_id,created_at);

CREATE TABLE post_reports (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    post_id INTEGER REFERENCES posts(id) ON DELETE SET NULL,
    blog_id INTEGER REFERENCES blogs(id) ON DELETE SET NULL,
    owner_user_id INTEGER REFERENCES users(id) ON DELETE SET NULL,
    reporter_user_id INTEGER REFERENCES users(id) ON DELETE SET NULL,
    reason TEXT NOT NULL CHECK(reason IN ('copyright','privacy','harassment','spam','other')),
    details TEXT NOT NULL,
    post_title TEXT NOT NULL,
    post_url TEXT NOT NULL,
    status TEXT NOT NULL DEFAULT 'open' CHECK(status IN ('open','reviewing','resolved','dismissed')),
    reviewed_by INTEGER REFERENCES users(id) ON DELETE SET NULL,
    reviewed_at INTEGER,
    contact_thread_id INTEGER REFERENCES community_threads(id) ON DELETE SET NULL,
    created_at INTEGER NOT NULL
);
CREATE INDEX idx_post_reports_queue ON post_reports(status,created_at);
CREATE INDEX idx_post_reports_post ON post_reports(post_id,created_at);

CREATE TABLE community_rate_limits (
    scope TEXT NOT NULL,
    address_hash TEXT NOT NULL,
    window_start INTEGER NOT NULL,
    request_count INTEGER NOT NULL,
    PRIMARY KEY(scope,address_hash,window_start)
);
