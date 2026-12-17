ALTER TABLE mastodon_account_outbox
    ADD COLUMN remote_checked_at BIGINT UNSIGNED NULL,
    ADD COLUMN remote_check_requested TINYINT(1) NOT NULL DEFAULT 0,
    ADD INDEX idx_mastodon_outbox_remote_check(status,remote_check_requested,remote_checked_at);

ALTER TABLE bluesky_account_outbox
    ADD COLUMN remote_checked_at BIGINT UNSIGNED NULL,
    ADD COLUMN remote_check_requested TINYINT(1) NOT NULL DEFAULT 0,
    ADD INDEX idx_bluesky_outbox_remote_check(status,remote_check_requested,remote_checked_at);
