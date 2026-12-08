CREATE TABLE IF NOT EXISTS editor_media_uploads (
    media_id BIGINT UNSIGNED PRIMARY KEY,
    token CHAR(64) NOT NULL,
    created_at BIGINT NOT NULL,
    INDEX idx_editor_media_uploads_token(token,created_at),
    FOREIGN KEY(media_id) REFERENCES media_assets(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
