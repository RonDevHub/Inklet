ALTER TABLE mastodon_accounts
    ADD COLUMN profile_url VARCHAR(1000) NULL,
    ADD COLUMN avatar_url VARCHAR(1000) NULL;

ALTER TABLE bluesky_accounts
    ADD COLUMN profile_url VARCHAR(1000) NULL,
    ADD COLUMN avatar_url VARCHAR(1000) NULL;

ALTER TABLE mastodon_account_outbox
    ADD COLUMN remote_status_url VARCHAR(2000) NULL;

ALTER TABLE bluesky_account_outbox
    ADD COLUMN remote_status_url VARCHAR(2000) NULL;
