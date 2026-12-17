ALTER TABLE mastodon_account_outbox ADD COLUMN remote_checked_at INTEGER;
ALTER TABLE mastodon_account_outbox ADD COLUMN remote_check_requested INTEGER NOT NULL DEFAULT 0;
CREATE INDEX IF NOT EXISTS idx_mastodon_outbox_remote_check
    ON mastodon_account_outbox(status,remote_check_requested,remote_checked_at);

ALTER TABLE bluesky_account_outbox ADD COLUMN remote_checked_at INTEGER;
ALTER TABLE bluesky_account_outbox ADD COLUMN remote_check_requested INTEGER NOT NULL DEFAULT 0;
CREATE INDEX IF NOT EXISTS idx_bluesky_outbox_remote_check
    ON bluesky_account_outbox(status,remote_check_requested,remote_checked_at);
