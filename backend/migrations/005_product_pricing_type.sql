ALTER TABLE products
  ADD COLUMN pricing_type ENUM('weight','unit') NOT NULL DEFAULT 'weight' AFTER category_id;

