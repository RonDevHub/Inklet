CREATE TABLE writing_daily_activity (
    blog_id INTEGER NOT NULL REFERENCES blogs(id) ON DELETE CASCADE,
    activity_date TEXT NOT NULL,
    words_added INTEGER NOT NULL CHECK(words_added >= 0),
    PRIMARY KEY(blog_id, activity_date)
);
