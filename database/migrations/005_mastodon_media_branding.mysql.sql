CREATE TABLE IF NOT EXISTS blog_metadata (
    blog_id BIGINT UNSIGNED PRIMARY KEY,
    signature TEXT NULL,
    FOREIGN KEY(blog_id) REFERENCES blogs(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS mastodon_accounts (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id BIGINT UNSIGNED NOT NULL,
    instance_url VARCHAR(255) NOT NULL,
    account_handle VARCHAR(190) NOT NULL,
    access_token_encrypted TEXT NOT NULL,
    status_template TEXT NOT NULL,
    auto_publish TINYINT NOT NULL DEFAULT 0,
    created_at BIGINT NOT NULL,
    updated_at BIGINT NOT NULL,
    UNIQUE KEY uq_mastodon_account(user_id,instance_url,account_handle),
    INDEX idx_mastodon_accounts_user(user_id),
    FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
INSERT IGNORE INTO mastodon_accounts(user_id,instance_url,account_handle,access_token_encrypted,status_template,auto_publish,created_at,updated_at)
SELECT user_id,instance_url,CONCAT('legacy-',user_id),access_token_encrypted,status_template,auto_publish,updated_at,updated_at
FROM mastodon_connections;

CREATE TABLE IF NOT EXISTS mastodon_account_outbox (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    post_id BIGINT UNSIGNED NOT NULL,
    account_id BIGINT UNSIGNED NOT NULL,
    event_key VARCHAR(64) NOT NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'pending',
    attempts INT UNSIGNED NOT NULL DEFAULT 0,
    remote_status_id VARCHAR(100) NULL,
    published_at BIGINT NULL,
    last_error TEXT NULL,
    created_at BIGINT NOT NULL,
    updated_at BIGINT NOT NULL,
    UNIQUE KEY uq_mastodon_account_outbox_event(post_id,account_id,event_key),
    INDEX idx_mastodon_account_outbox_status(status,updated_at),
    INDEX idx_mastodon_account_outbox_account(account_id,status),
    FOREIGN KEY(post_id) REFERENCES posts(id) ON DELETE CASCADE,
    FOREIGN KEY(account_id) REFERENCES mastodon_accounts(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
INSERT IGNORE INTO mastodon_account_outbox(id,post_id,account_id,event_key,status,attempts,remote_status_id,published_at,last_error,created_at,updated_at)
SELECT o.id,o.post_id,a.id,o.event_key,o.status,o.attempts,o.remote_status_id,o.published_at,o.last_error,o.created_at,o.updated_at
FROM mastodon_outbox o
JOIN posts p ON p.id=o.post_id
JOIN blogs b ON b.id=p.blog_id
JOIN mastodon_accounts a ON a.user_id=b.user_id;

CREATE TABLE IF NOT EXISTS media_assets (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    blog_id BIGINT UNSIGNED NOT NULL,
    filename VARCHAR(190) NOT NULL UNIQUE,
    mime_type VARCHAR(100) NOT NULL,
    size_bytes BIGINT UNSIGNED NOT NULL,
    width INT UNSIGNED NULL,
    height INT UNSIGNED NULL,
    created_at BIGINT NOT NULL,
    INDEX idx_media_assets_blog(blog_id),
    FOREIGN KEY(blog_id) REFERENCES blogs(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS post_media (
    post_id BIGINT UNSIGNED NOT NULL,
    media_id BIGINT UNSIGNED NOT NULL,
    position INT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY(post_id,media_id),
    INDEX idx_post_media_post(post_id,position),
    FOREIGN KEY(post_id) REFERENCES posts(id) ON DELETE CASCADE,
    FOREIGN KEY(media_id) REFERENCES media_assets(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS site_assets (
    kind VARCHAR(32) PRIMARY KEY,
    filename VARCHAR(190) NOT NULL UNIQUE,
    mime_type VARCHAR(100) NOT NULL,
    size_bytes BIGINT UNSIGNED NOT NULL,
    width INT UNSIGNED NOT NULL,
    height INT UNSIGNED NOT NULL,
    updated_at BIGINT NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
