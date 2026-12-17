CREATE TABLE IF NOT EXISTS bluesky_accounts (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id BIGINT UNSIGNED NOT NULL,
    blog_id BIGINT UNSIGNED NOT NULL,
    service_url VARCHAR(255) NOT NULL,
    account_handle VARCHAR(190) NOT NULL,
    account_did VARCHAR(255) NOT NULL,
    app_password_encrypted TEXT NOT NULL,
    status_template VARCHAR(1000) NOT NULL DEFAULT '{title} {url}',
    auto_publish TINYINT(1) NOT NULL DEFAULT 0,
    created_at BIGINT NOT NULL,
    updated_at BIGINT NOT NULL,
    UNIQUE KEY uq_bluesky_account_blog(blog_id,service_url,account_handle),
    INDEX idx_bluesky_accounts_blog(blog_id),
    FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY(blog_id) REFERENCES blogs(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS bluesky_account_outbox (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    post_id BIGINT UNSIGNED NOT NULL,
    account_id BIGINT UNSIGNED NOT NULL,
    event_key VARCHAR(64) NOT NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'pending',
    attempts INT UNSIGNED NOT NULL DEFAULT 0,
    remote_status_id VARCHAR(255) NULL,
    published_at BIGINT NULL,
    last_error TEXT NULL,
    created_at BIGINT NOT NULL,
    updated_at BIGINT NOT NULL,
    UNIQUE KEY uq_bluesky_account_outbox_event(post_id,account_id,event_key),
    INDEX idx_bluesky_account_outbox_status(status,updated_at),
    INDEX idx_bluesky_account_outbox_account(account_id,status),
    FOREIGN KEY(post_id) REFERENCES posts(id) ON DELETE CASCADE,
    FOREIGN KEY(account_id) REFERENCES bluesky_accounts(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
