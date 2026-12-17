CREATE TABLE community_reach_restrictions (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    report_id INTEGER NOT NULL UNIQUE REFERENCES post_reports(id) ON DELETE CASCADE,
    target_type TEXT NOT NULL CHECK(target_type IN ('post','blog')),
    target_id INTEGER NOT NULL,
    active INTEGER NOT NULL DEFAULT 1 CHECK(active IN (0,1)),
    created_by INTEGER REFERENCES users(id) ON DELETE SET NULL,
    created_at INTEGER NOT NULL,
    lifted_by INTEGER REFERENCES users(id) ON DELETE SET NULL,
    lifted_at INTEGER
);
CREATE INDEX idx_community_reach_target
    ON community_reach_restrictions(target_type,target_id,active);
