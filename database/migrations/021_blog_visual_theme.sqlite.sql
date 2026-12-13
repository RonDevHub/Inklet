ALTER TABLE blogs
    ADD COLUMN visual_theme TEXT NOT NULL DEFAULT 'paper'
    CHECK(visual_theme IN ('paper', 'notebook', 'glass', 'editorial', 'linen', 'focus'));
