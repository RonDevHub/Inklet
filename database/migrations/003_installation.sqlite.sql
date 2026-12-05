CREATE TABLE IF NOT EXISTS installation_state (id INTEGER PRIMARY KEY CHECK(id=1),completed_at INTEGER);
INSERT OR IGNORE INTO installation_state(id,completed_at) VALUES(1,NULL);
