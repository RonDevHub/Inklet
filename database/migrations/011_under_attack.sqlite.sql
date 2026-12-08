CREATE TABLE IF NOT EXISTS under_attack_configuration (
    id INTEGER PRIMARY KEY CHECK (id = 1),
    enabled INTEGER NOT NULL DEFAULT 0,
    cookie_hours INTEGER NOT NULL DEFAULT 24 CHECK (cookie_hours IN (1, 6, 12, 24, 48, 72, 168))
);

INSERT OR IGNORE INTO under_attack_configuration(id,enabled,cookie_hours) VALUES(1,0,24);
