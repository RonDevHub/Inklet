CREATE TABLE IF NOT EXISTS user_profiles (user_id INTEGER PRIMARY KEY REFERENCES users(id) ON DELETE CASCADE,username TEXT NOT NULL UNIQUE);
INSERT OR IGNORE INTO user_profiles(user_id,username) SELECT id,'user-' || id FROM users;
