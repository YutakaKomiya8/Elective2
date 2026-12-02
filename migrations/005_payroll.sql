-- Phase 6 — payroll_records (PDF page 5 payroll computation)

CREATE TABLE IF NOT EXISTS payroll_records (
  id                        SERIAL PRIMARY KEY,
  employee_id               INT NOT NULL REFERENCES employees(id) ON DELETE CASCADE,
  paydate                   DATE NOT NULL,

  basic_rate                NUMERIC(12,2) NOT NULL DEFAULT 0,
  basic_hours               NUMERIC(10,2) NOT NULL DEFAULT 0,
  basic_income              NUMERIC(12,2) NOT NULL DEFAULT 0,

  hono_rate                 NUMERIC(12,2) NOT NULL DEFAULT 0,
  hono_hours                NUMERIC(10,2) NOT NULL DEFAULT 0,
  hono_income               NUMERIC(12,2) NOT NULL DEFAULT 0,

  other_rate                NUMERIC(12,2) NOT NULL DEFAULT 0,
  other_hours               NUMERIC(10,2) NOT NULL DEFAULT 0,
  other_income              NUMERIC(12,2) NOT NULL DEFAULT 0,

  sss_contribution          NUMERIC(12,2) NOT NULL DEFAULT 0,
  philhealth_contribution   NUMERIC(12,2) NOT NULL DEFAULT 0,
  pagibig_contribution      NUMERIC(12,2) NOT NULL DEFAULT 0,
  tax_contribution          NUMERIC(12,2) NOT NULL DEFAULT 0,

  sss_loan                  NUMERIC(12,2) NOT NULL DEFAULT 0,
  pagibig_loan              NUMERIC(12,2) NOT NULL DEFAULT 0,
  faculty_savings_dep       NUMERIC(12,2) NOT NULL DEFAULT 0,
  faculty_savings_loan      NUMERIC(12,2) NOT NULL DEFAULT 0,
  salary_loan               NUMERIC(12,2) NOT NULL DEFAULT 0,
  other_loans               NUMERIC(12,2) NOT NULL DEFAULT 0,

  gross_income              NUMERIC(12,2) NOT NULL DEFAULT 0,
  total_deductions          NUMERIC(12,2) NOT NULL DEFAULT 0,
  net_income                NUMERIC(12,2) NOT NULL DEFAULT 0,

  created_at                TIMESTAMPTZ NOT NULL DEFAULT NOW(),
  updated_at                TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

CREATE INDEX IF NOT EXISTS idx_payroll_emp_date ON payroll_records(employee_id, paydate DESC);
