CREATE TABLE IF NOT EXISTS remember_tokens (
    selector CHAR(32) PRIMARY KEY,
    user_id BIGINT UNSIGNED NOT NULL,
    token_hash CHAR(64) NOT NULL,
    expires_at BIGINT NOT NULL,
    created_at BIGINT NOT NULL,
    INDEX idx_remember_tokens_user (user_id),
    INDEX idx_remember_tokens_expiry (expires_at),
    CONSTRAINT fk_remember_tokens_user FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
