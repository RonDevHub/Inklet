ALTER TABLE blogs
    DROP INDEX user_id,
    ADD INDEX idx_blogs_user(user_id);

DELETE FROM mastodon_accounts
WHERE user_id NOT IN (SELECT user_id FROM blogs);

ALTER TABLE mastodon_accounts
    ADD COLUMN blog_id BIGINT UNSIGNED NULL AFTER user_id;

UPDATE mastodon_accounts a
JOIN blogs b ON b.user_id=a.user_id
SET a.blog_id=b.id;

ALTER TABLE mastodon_accounts
    MODIFY blog_id BIGINT UNSIGNED NOT NULL,
    DROP INDEX uq_mastodon_account,
    ADD UNIQUE KEY uq_mastodon_account_blog(blog_id,instance_url,account_handle),
    ADD INDEX idx_mastodon_accounts_blog(blog_id),
    ADD CONSTRAINT fk_mastodon_accounts_blog
        FOREIGN KEY(blog_id) REFERENCES blogs(id) ON DELETE CASCADE;
