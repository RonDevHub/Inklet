CREATE TABLE post_report_rate_limits (
    post_id BIGINT UNSIGNED NOT NULL,
    address_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    reported_at BIGINT UNSIGNED NOT NULL,
    PRIMARY KEY(post_id,address_hash),
    KEY idx_post_report_rate_limits_reported_at(reported_at),
    CONSTRAINT fk_post_report_rate_limits_post FOREIGN KEY (post_id) REFERENCES posts(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
