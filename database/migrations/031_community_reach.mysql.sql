CREATE TABLE community_reach_restrictions (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    report_id BIGINT UNSIGNED NOT NULL UNIQUE,
    target_type VARCHAR(8) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    target_id BIGINT UNSIGNED NOT NULL,
    active TINYINT(1) NOT NULL DEFAULT 1,
    created_by BIGINT UNSIGNED NULL,
    created_at BIGINT NOT NULL,
    lifted_by BIGINT UNSIGNED NULL,
    lifted_at BIGINT NULL,
    KEY idx_community_reach_target(target_type,target_id,active),
    CONSTRAINT fk_community_reach_report FOREIGN KEY (report_id) REFERENCES post_reports(id) ON DELETE CASCADE,
    CONSTRAINT fk_community_reach_created_by FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT fk_community_reach_lifted_by FOREIGN KEY (lifted_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
