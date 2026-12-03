-- Phase 14 — Admin-initiated password reset.
-- When admin resets a user's password, the temp password is flashed once and
-- must_change_password = TRUE forces the user to pick a new one at next login.
ALTER TABLE users ADD COLUMN IF NOT EXISTS must_change_password BOOLEAN NOT NULL DEFAULT FALSE;
