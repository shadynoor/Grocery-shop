CREATE TABLE IF NOT EXISTS order_status_history (
  id INT AUTO_INCREMENT PRIMARY KEY,
  order_id INT NOT NULL,
  stage VARCHAR(64) NOT NULL,
  note VARCHAR(255) NULL,
  changed_by VARCHAR(255) NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE,
  INDEX (order_id),
  INDEX (created_at)
);

ALTER TABLE orders
  ADD COLUMN estimated_delivery_at TIMESTAMP NULL AFTER updated_at;

