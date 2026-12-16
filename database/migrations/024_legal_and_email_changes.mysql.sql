ALTER TABLE users
    ADD COLUMN blogging_rules_accepted_at BIGINT NULL,
    ADD COLUMN blogging_rules_hash CHAR(64) NULL;

CREATE TABLE email_change_tokens (
    user_id BIGINT UNSIGNED PRIMARY KEY,
    pending_email VARCHAR(254) NOT NULL UNIQUE,
    token_hash CHAR(64) NOT NULL UNIQUE,
    expires_at BIGINT NOT NULL,
    created_at BIGINT NOT NULL,
    FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
