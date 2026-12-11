ALTER TABLE posts ADD FULLTEXT INDEX posts_fulltext_idx (title,excerpt,body_markdown);
