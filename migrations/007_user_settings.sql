-- Phase 11 — per-user preferences (settings)

CREATE TABLE IF NOT EXISTS user_settings (
  user_id INT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
  key     VARCHAR(60) NOT NULL,
  value   TEXT,
  PRIMARY KEY (user_id, key)
);
