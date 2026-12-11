DROP TABLE IF EXISTS writing_daily_activity;
CREATE TABLE writing_daily_totals (
    blog_id BIGINT UNSIGNED NOT NULL,
    activity_date DATE NOT NULL,
    starting_words BIGINT UNSIGNED NOT NULL,
    words_written BIGINT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY(blog_id, activity_date),
    FOREIGN KEY(blog_id) REFERENCES blogs(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
