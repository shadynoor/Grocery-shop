ALTER TABLE users
  ADD COLUMN status ENUM('active','inactive') NOT NULL DEFAULT 'active' AFTER role,
  ADD COLUMN last_login_at TIMESTAMP NULL AFTER status,
  ADD COLUMN avatar_url VARCHAR(500) NULL AFTER last_login_at;

