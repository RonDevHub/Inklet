CREATE TABLE IF NOT EXISTS post_schedules (
    post_id INTEGER PRIMARY KEY REFERENCES posts(id) ON DELETE CASCADE,
    scheduled_at INTEGER NOT NULL,
    created_at INTEGER NOT NULL
);
CREATE INDEX IF NOT EXISTS idx_post_schedules_due ON post_schedules(scheduled_at,post_id);
