CREATE TABLE IF NOT EXISTS post_schedules (
    post_id BIGINT UNSIGNED PRIMARY KEY,
    scheduled_at BIGINT NOT NULL,
    created_at BIGINT NOT NULL,
    INDEX idx_post_schedules_due (scheduled_at, post_id),
    CONSTRAINT fk_post_schedules_post FOREIGN KEY(post_id) REFERENCES posts(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
