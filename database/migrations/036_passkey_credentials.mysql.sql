CREATE TABLE IF NOT EXISTS passkey_credentials (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id BIGINT UNSIGNED NOT NULL,
    credential_id VARCHAR(1024) CHARACTER SET ascii COLLATE ascii_bin NOT NULL UNIQUE,
    public_key TEXT NOT NULL,
    sign_count BIGINT UNSIGNED NOT NULL DEFAULT 0,
    name VARCHAR(80) NOT NULL,
    created_at BIGINT NOT NULL,
    last_used_at BIGINT NULL,
    INDEX idx_passkey_credentials_user(user_id),
    FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
