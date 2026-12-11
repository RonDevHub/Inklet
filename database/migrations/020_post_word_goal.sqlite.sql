ALTER TABLE blog_metadata
    ADD COLUMN post_word_goal INTEGER NOT NULL DEFAULT 0 CHECK(post_word_goal BETWEEN 0 AND 100000);
