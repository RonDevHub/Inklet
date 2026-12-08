CREATE TABLE IF NOT EXISTS under_attack_configuration (
    id TINYINT UNSIGNED PRIMARY KEY,
    enabled TINYINT UNSIGNED NOT NULL DEFAULT 0,
    cookie_hours SMALLINT UNSIGNED NOT NULL DEFAULT 24
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT IGNORE INTO under_attack_configuration(id,enabled,cookie_hours) VALUES(1,0,24);
