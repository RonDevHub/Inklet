ALTER TABLE mastodon_accounts
    ADD COLUMN profile_checked_at BIGINT NULL;

ALTER TABLE bluesky_accounts
    ADD COLUMN profile_checked_at BIGINT NULL;
