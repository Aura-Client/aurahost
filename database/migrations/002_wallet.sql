-- AuraHost: portfel, doładowania Stripe i kategorie pakietów
ALTER TABLE users
  ADD COLUMN wallet_balance_grosz INT UNSIGNED NOT NULL DEFAULT 0 AFTER status;

ALTER TABLE products
  ADD COLUMN category VARCHAR(60) NOT NULL DEFAULT 'Minecraft' AFTER description;

CREATE TABLE wallet_topups (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  amount_grosz INT UNSIGNED NOT NULL,
  status ENUM('pending','paid','failed','canceled') NOT NULL DEFAULT 'pending',
  stripe_session_id VARCHAR(255) NULL UNIQUE,
  stripe_payment_intent VARCHAR(255) NULL,
  stripe_event_id VARCHAR(255) NULL UNIQUE,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX (user_id, created_at),
  FOREIGN KEY (user_id) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE wallet_transactions (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  direction ENUM('credit','debit') NOT NULL,
  amount_grosz INT UNSIGNED NOT NULL,
  topup_id INT UNSIGNED NULL UNIQUE,
  order_id INT UNSIGNED NULL UNIQUE,
  description VARCHAR(255) NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX (user_id, created_at),
  FOREIGN KEY (user_id) REFERENCES users(id),
  FOREIGN KEY (topup_id) REFERENCES wallet_topups(id),
  FOREIGN KEY (order_id) REFERENCES orders(id)
) ENGINE=InnoDB;
