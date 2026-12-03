-- Phase 13 — Soft-archive employees that can't be hard-deleted because they
-- have payroll_records referencing them. Archived rows hide from Employee Report
-- (and the Payroll employee search) by default but stay available for history.
ALTER TABLE employees ADD COLUMN IF NOT EXISTS archived BOOLEAN NOT NULL DEFAULT FALSE;
ALTER TABLE employees ADD COLUMN IF NOT EXISTS archived_at TIMESTAMPTZ;
CREATE INDEX IF NOT EXISTS idx_employees_archived ON employees(archived);
