-- Phase 0 — users table
CREATE TABLE IF NOT EXISTS users (
  id            SERIAL PRIMARY KEY,
  employee_no   VARCHAR(20) UNIQUE,
  username      VARCHAR(40) NOT NULL UNIQUE,
  password_hash TEXT NOT NULL,
  first_name    VARCHAR(80) NOT NULL,
  middle_name   VARCHAR(80),
  last_name     VARCHAR(80) NOT NULL,
  suffix        VARCHAR(10),
  department    VARCHAR(80),
  designation   VARCHAR(80),
  user_type     VARCHAR(20) NOT NULL DEFAULT 'admin',
  user_status   VARCHAR(20) NOT NULL DEFAULT 'active',
  photo_path    TEXT,
  created_at    TIMESTAMPTZ NOT NULL DEFAULT NOW(),
  updated_at    TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

CREATE TABLE IF NOT EXISTS _migrations (
  id         SERIAL PRIMARY KEY,
  filename   TEXT UNIQUE NOT NULL,
  ran_at     TIMESTAMPTZ NOT NULL DEFAULT NOW()
);
