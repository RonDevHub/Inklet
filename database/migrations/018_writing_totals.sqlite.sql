DROP TABLE IF EXISTS writing_daily_activity;
CREATE TABLE writing_daily_totals (
    blog_id INTEGER NOT NULL REFERENCES blogs(id) ON DELETE CASCADE,
    activity_date TEXT NOT NULL,
    starting_words INTEGER NOT NULL CHECK(starting_words >= 0),
    words_written INTEGER NOT NULL DEFAULT 0 CHECK(words_written >= 0),
    PRIMARY KEY(blog_id, activity_date)
);
