USE easebank;
-- Run this after demo_setup.sql and upcoming_setup.sql.

-- which partner app / plan a bill came from
ALTER TABLE subscriptions
  ADD COLUMN IF NOT EXISTS provider VARCHAR(30) NULL,
  ADD COLUMN IF NOT EXISTS plan VARCHAR(60) NULL;

-- the "Pay with Ease Bank" checkouts created by the partner app
CREATE TABLE IF NOT EXISTS checkout_sessions (
  token CHAR(32) PRIMARY KEY,
  acc_id INT NOT NULL,
  provider VARCHAR(30) NOT NULL,
  plan_id VARCHAR(30) NOT NULL,
  plan_name VARCHAR(60) NOT NULL,
  amount DECIMAL(12,2) NOT NULL,
  status ENUM('created','paid','cancelled') NOT NULL DEFAULT 'created',
  reference VARCHAR(20) NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX (acc_id), INDEX (reference)
) ENGINE=InnoDB;

-- Put EVERY existing account back at 20,500 (school demo). Delete this line if you want to keep current balances.
UPDATE accounts SET balance = 20500.00;
