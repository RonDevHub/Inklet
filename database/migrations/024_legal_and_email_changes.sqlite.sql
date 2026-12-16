ALTER TABLE users
    ADD COLUMN blogging_rules_accepted_at INTEGER;

ALTER TABLE users
    ADD COLUMN blogging_rules_hash TEXT;

CREATE TABLE email_change_tokens (
    user_id INTEGER PRIMARY KEY REFERENCES users(id) ON DELETE CASCADE,
    pending_email TEXT NOT NULL UNIQUE,
    token_hash TEXT NOT NULL UNIQUE,
    expires_at INTEGER NOT NULL,
    created_at INTEGER NOT NULL
);
