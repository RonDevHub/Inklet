ALTER TABLE blogs
    ADD COLUMN title_font VARCHAR(40) NOT NULL DEFAULT 'system',
    ADD COLUMN article_font VARCHAR(40) NOT NULL DEFAULT 'system',
    ADD COLUMN code_font VARCHAR(40) NOT NULL DEFAULT 'system';
