CREATE TABLE IF NOT EXISTS user_checkout_profiles (
  user_id INT PRIMARY KEY,
  shipping_name VARCHAR(255) NOT NULL,
  shipping_address TEXT NOT NULL,
  shipping_phone VARCHAR(32) NOT NULL,
  shipping_email VARCHAR(255) NULL,
  billing_name VARCHAR(255) NULL,
  billing_address TEXT NULL,
  billing_phone VARCHAR(32) NULL,
  preferred_payment_method ENUM('cod','online') NOT NULL DEFAULT 'cod',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NULL,
  CONSTRAINT fk_user_checkout_profiles_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);

