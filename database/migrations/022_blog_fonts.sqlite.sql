ALTER TABLE blogs
    ADD COLUMN title_font TEXT NOT NULL DEFAULT 'system';
ALTER TABLE blogs
    ADD COLUMN article_font TEXT NOT NULL DEFAULT 'system';
ALTER TABLE blogs
    ADD COLUMN code_font TEXT NOT NULL DEFAULT 'system';
