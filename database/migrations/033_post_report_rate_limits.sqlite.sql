CREATE TABLE post_report_rate_limits (
    post_id INTEGER NOT NULL REFERENCES posts(id) ON DELETE CASCADE,
    address_hash TEXT NOT NULL,
    reported_at INTEGER NOT NULL,
    PRIMARY KEY(post_id,address_hash)
);
CREATE INDEX idx_post_report_rate_limits_reported_at
    ON post_report_rate_limits(reported_at);
