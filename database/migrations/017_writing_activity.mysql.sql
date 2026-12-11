CREATE TABLE writing_daily_activity (
    blog_id BIGINT UNSIGNED NOT NULL,
    activity_date DATE NOT NULL,
    words_added BIGINT UNSIGNED NOT NULL,
    PRIMARY KEY(blog_id, activity_date),
    FOREIGN KEY(blog_id) REFERENCES blogs(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
