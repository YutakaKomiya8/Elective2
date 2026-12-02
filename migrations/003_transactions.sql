-- Phase 1 — POS transactions + line items + sale-id sequence

CREATE SEQUENCE IF NOT EXISTS sale_id_seq;

CREATE TABLE IF NOT EXISTS transactions (
  id            SERIAL PRIMARY KEY,
  sale_id       VARCHAR(10) UNIQUE NOT NULL,
  aisle         VARCHAR(20) NOT NULL,
  discount_type VARCHAR(20) NOT NULL,
  discount_rate NUMERIC(5,4) NOT NULL,
  subtotal      NUMERIC(12,2) NOT NULL,
  discount_amt  NUMERIC(12,2) NOT NULL,
  total         NUMERIC(12,2) NOT NULL,
  cash_given    NUMERIC(12,2) NOT NULL,
  change_due    NUMERIC(12,2) NOT NULL,
  cashier_id    INT REFERENCES users(id),
  created_at    TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

CREATE TABLE IF NOT EXISTS transaction_items (
  id             SERIAL PRIMARY KEY,
  transaction_id INT NOT NULL REFERENCES transactions(id) ON DELETE CASCADE,
  product_id     VARCHAR(40) NOT NULL REFERENCES products(id),
  quantity       INT NOT NULL,
  unit_price     NUMERIC(12,2) NOT NULL,
  line_total     NUMERIC(12,2) NOT NULL
);
CREATE INDEX IF NOT EXISTS idx_txitems_tx ON transaction_items(transaction_id);
