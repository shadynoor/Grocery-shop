ALTER TABLE users
  MODIFY COLUMN role ENUM('user','admin','guest','delivery') NOT NULL DEFAULT 'user';

ALTER TABLE orders
  ADD COLUMN assigned_delivery_id INT NULL AFTER user_id;

ALTER TABLE orders
  ADD CONSTRAINT fk_orders_assigned_delivery
  FOREIGN KEY (assigned_delivery_id) REFERENCES users(id)
  ON DELETE SET NULL;

CREATE INDEX idx_orders_assigned_delivery_id ON orders (assigned_delivery_id);

