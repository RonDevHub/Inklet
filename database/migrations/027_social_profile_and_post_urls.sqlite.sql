ALTER TABLE mastodon_accounts ADD COLUMN profile_url TEXT;
ALTER TABLE mastodon_accounts ADD COLUMN avatar_url TEXT;
ALTER TABLE bluesky_accounts ADD COLUMN profile_url TEXT;
ALTER TABLE bluesky_accounts ADD COLUMN avatar_url TEXT;
ALTER TABLE mastodon_account_outbox ADD COLUMN remote_status_url TEXT;
ALTER TABLE bluesky_account_outbox ADD COLUMN remote_status_url TEXT;
