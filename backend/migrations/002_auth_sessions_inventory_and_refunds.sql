ALTER TABLE orders
  ADD COLUMN expires_at DATETIME NULL,
  ADD COLUMN stock_released_at DATETIME NULL,
  ADD INDEX orders_expiry(expires_at, payment_status, order_status);

ALTER TABLE payments
  ADD COLUMN refund_reference VARCHAR(160) NULL,
  ADD COLUMN refund_reason VARCHAR(500) NULL,
  ADD COLUMN refunded_at DATETIME NULL;

CREATE TABLE auth_sessions (
  session_id VARCHAR(128) NOT NULL PRIMARY KEY,
  user_id BIGINT UNSIGNED NULL,
  session_data LONGBLOB NOT NULL,
  ip_address VARCHAR(45) NULL,
  user_agent VARCHAR(255) NULL,
  expires_at DATETIME NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT auth_sessions_user_fk FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE,
  INDEX auth_sessions_user_expiry(user_id, expires_at),
  INDEX auth_sessions_expiry(expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
