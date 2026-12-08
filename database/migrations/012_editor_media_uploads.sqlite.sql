CREATE TABLE IF NOT EXISTS editor_media_uploads (
    media_id INTEGER PRIMARY KEY REFERENCES media_assets(id) ON DELETE CASCADE,
    token TEXT NOT NULL,
    created_at INTEGER NOT NULL
);
CREATE INDEX IF NOT EXISTS idx_editor_media_uploads_token ON editor_media_uploads(token,created_at);
