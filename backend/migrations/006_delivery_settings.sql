CREATE TABLE IF NOT EXISTS delivery_settings (
  id INT PRIMARY KEY,
  store_lat DECIMAL(10,7) NOT NULL,
  store_lng DECIMAL(10,7) NOT NULL,
  price_per_km DECIMAL(10,2) NOT NULL,
  min_fee DECIMAL(10,2) NOT NULL,
  free_over_amount DECIMAL(10,2) NOT NULL,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);

INSERT INTO delivery_settings (id, store_lat, store_lng, price_per_km, min_fee, free_over_amount)
VALUES (1, 0, 0, 0, 0, 0)
ON DUPLICATE KEY UPDATE id = id;

