CREATE TABLE IF NOT EXISTS captcha_provider_settings (
    id INTEGER PRIMARY KEY CHECK (id = 1),
    cap_endpoint TEXT NOT NULL DEFAULT ''
);
