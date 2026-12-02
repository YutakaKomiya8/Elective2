-- Phase 3 — shared query log for all four report pages
-- (sales, employee, payroll, user_account). Writes on every search POST.

CREATE TABLE IF NOT EXISTS report_queries (
  id            SERIAL PRIMARY KEY,
  user_id       INT NOT NULL REFERENCES users(id),
  report_type   VARCHAR(40) NOT NULL,     -- sales | employee | payroll | user_account
  query_text    TEXT,
  result_count  INT NOT NULL,
  created_at    TIMESTAMPTZ NOT NULL DEFAULT NOW()
);
CREATE INDEX IF NOT EXISTS idx_rq_type_time ON report_queries(report_type, created_at DESC);
