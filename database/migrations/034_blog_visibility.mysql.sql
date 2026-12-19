ALTER TABLE blogs
    ADD COLUMN visibility VARCHAR(20) NOT NULL DEFAULT 'unlisted',
    ADD COLUMN visibility_password_hash VARCHAR(255) NULL,
    ADD INDEX idx_blogs_visibility(visibility);

CREATE TABLE blog_password_attempts (
    blog_id BIGINT UNSIGNED NOT NULL,
    address_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    window_start BIGINT UNSIGNED NOT NULL,
    request_count INT UNSIGNED NOT NULL,
    PRIMARY KEY(blog_id,address_hash,window_start),
    KEY idx_blog_password_attempts_window(window_start),
    CONSTRAINT fk_blog_password_attempts_blog FOREIGN KEY (blog_id) REFERENCES blogs(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
