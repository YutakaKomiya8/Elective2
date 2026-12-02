-- Product stock level (inventory control).
-- Decremented on POS SAVE; incremented when a SAVED transaction is updated to fewer units.

ALTER TABLE products ADD COLUMN IF NOT EXISTS stock INTEGER NOT NULL DEFAULT 0;

-- Seed every existing product with a starting stock of 100 so the system is usable
-- without manual data entry. Admins can change this per-product afterwards.
UPDATE products SET stock = 100 WHERE stock = 0;
