-- Phase 4 — employees table (matches PDF page 4 employee intake form)

CREATE TABLE IF NOT EXISTS employees (
  id                    SERIAL PRIMARY KEY,
  employee_no           VARCHAR(20) UNIQUE NOT NULL,
  first_name            VARCHAR(80) NOT NULL,
  middle_name           VARCHAR(80),
  last_name             VARCHAR(80) NOT NULL,
  suffix                VARCHAR(10),
  date_of_birth         DATE,
  gender                VARCHAR(20),
  nationality           VARCHAR(40) DEFAULT 'Filipino',
  civil_status          VARCHAR(20),
  department            VARCHAR(80),
  designation           VARCHAR(80),
  qualified_dep_status  VARCHAR(20),
  employee_status       VARCHAR(40),
  paydate               DATE,
  contact_no            VARCHAR(30),
  email                 VARCHAR(120),
  social_media          VARCHAR(40),
  social_media_id       VARCHAR(80),
  address_line_1        VARCHAR(160),
  address_line_2        VARCHAR(160),
  city_municipality     VARCHAR(80),
  state_province        VARCHAR(80),
  country               VARCHAR(80) DEFAULT 'Philippines',
  zip_code              VARCHAR(20),
  picture_path          TEXT,
  photo_upload          TEXT,
  created_at            TIMESTAMPTZ NOT NULL DEFAULT NOW(),
  updated_at            TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

CREATE INDEX IF NOT EXISTS idx_employees_name ON employees(last_name, first_name);
