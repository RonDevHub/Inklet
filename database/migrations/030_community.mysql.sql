ALTER TABLE blogs
    ADD COLUMN verified_at BIGINT NULL,
    ADD COLUMN verified_by BIGINT UNSIGNED NULL,
    ADD CONSTRAINT fk_blogs_verified_by FOREIGN KEY (verified_by) REFERENCES users(id) ON DELETE SET NULL;

CREATE TABLE community_announcements (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(180) NOT NULL,
    body_markdown TEXT NOT NULL,
    display_mode VARCHAR(16) NOT NULL,
    status VARCHAR(16) NOT NULL DEFAULT 'published',
    published_at BIGINT NOT NULL,
    expires_at BIGINT NULL,
    created_by BIGINT UNSIGNED NULL,
    created_at BIGINT NOT NULL,
    KEY idx_community_announcements_active(status,published_at,expires_at),
    CONSTRAINT fk_community_announcements_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE community_threads (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    owner_user_id BIGINT UNSIGNED NOT NULL,
    blog_id BIGINT UNSIGNED NULL,
    kind VARCHAR(32) NOT NULL,
    subject VARCHAR(180) NOT NULL,
    status VARCHAR(16) NOT NULL DEFAULT 'open',
    admin_unread TINYINT(1) NOT NULL DEFAULT 1,
    user_unread TINYINT(1) NOT NULL DEFAULT 0,
    source_report_id BIGINT UNSIGNED NULL,
    created_at BIGINT NOT NULL,
    updated_at BIGINT NOT NULL,
    KEY idx_community_threads_owner(owner_user_id,updated_at),
    KEY idx_community_threads_admin(admin_unread,status,updated_at),
    CONSTRAINT fk_community_threads_owner FOREIGN KEY (owner_user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_community_threads_blog FOREIGN KEY (blog_id) REFERENCES blogs(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE community_messages (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    thread_id BIGINT UNSIGNED NOT NULL,
    sender_user_id BIGINT UNSIGNED NULL,
    body_markdown TEXT NOT NULL,
    created_at BIGINT NOT NULL,
    KEY idx_community_messages_thread(thread_id,created_at,id),
    CONSTRAINT fk_community_messages_thread FOREIGN KEY (thread_id) REFERENCES community_threads(id) ON DELETE CASCADE,
    CONSTRAINT fk_community_messages_sender FOREIGN KEY (sender_user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE blog_verification_requests (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    blog_id BIGINT UNSIGNED NOT NULL,
    user_id BIGINT UNSIGNED NOT NULL,
    thread_id BIGINT UNSIGNED NOT NULL UNIQUE,
    reason TEXT NOT NULL,
    status VARCHAR(16) NOT NULL DEFAULT 'pending',
    reviewed_by BIGINT UNSIGNED NULL,
    reviewed_at BIGINT NULL,
    decision_note TEXT NULL,
    created_at BIGINT NOT NULL,
    updated_at BIGINT NOT NULL,
    KEY idx_blog_verification_queue(status,created_at),
    KEY idx_blog_verification_blog(blog_id,created_at),
    CONSTRAINT fk_blog_verification_blog FOREIGN KEY (blog_id) REFERENCES blogs(id) ON DELETE CASCADE,
    CONSTRAINT fk_blog_verification_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_blog_verification_thread FOREIGN KEY (thread_id) REFERENCES community_threads(id) ON DELETE CASCADE,
    CONSTRAINT fk_blog_verification_reviewer FOREIGN KEY (reviewed_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE post_reports (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    post_id BIGINT UNSIGNED NULL,
    blog_id BIGINT UNSIGNED NULL,
    owner_user_id BIGINT UNSIGNED NULL,
    reporter_user_id BIGINT UNSIGNED NULL,
    reason VARCHAR(24) NOT NULL,
    details TEXT NOT NULL,
    post_title VARCHAR(190) NOT NULL,
    post_url VARCHAR(1000) NOT NULL,
    status VARCHAR(16) NOT NULL DEFAULT 'open',
    reviewed_by BIGINT UNSIGNED NULL,
    reviewed_at BIGINT NULL,
    contact_thread_id BIGINT UNSIGNED NULL,
    created_at BIGINT NOT NULL,
    KEY idx_post_reports_queue(status,created_at),
    KEY idx_post_reports_post(post_id,created_at),
    CONSTRAINT fk_post_reports_post FOREIGN KEY (post_id) REFERENCES posts(id) ON DELETE SET NULL,
    CONSTRAINT fk_post_reports_blog FOREIGN KEY (blog_id) REFERENCES blogs(id) ON DELETE SET NULL,
    CONSTRAINT fk_post_reports_owner FOREIGN KEY (owner_user_id) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT fk_post_reports_reporter FOREIGN KEY (reporter_user_id) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT fk_post_reports_reviewer FOREIGN KEY (reviewed_by) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT fk_post_reports_thread FOREIGN KEY (contact_thread_id) REFERENCES community_threads(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE community_rate_limits (
    scope VARCHAR(24) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    address_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    window_start BIGINT NOT NULL,
    request_count INT UNSIGNED NOT NULL,
    PRIMARY KEY(scope,address_hash,window_start)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
