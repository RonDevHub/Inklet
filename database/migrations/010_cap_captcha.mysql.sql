CREATE TABLE IF NOT EXISTS captcha_provider_settings (
    id TINYINT UNSIGNED PRIMARY KEY,
    cap_endpoint TEXT NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
