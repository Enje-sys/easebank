USE easebank;
-- bill payments are recorded in transactions with no receiver account
ALTER TABLE transactions
  MODIFY receiver_acc_id INT NULL,
  ADD COLUMN IF NOT EXISTS note VARCHAR(100) NULL;

-- category + monthly/one-time for each bill
ALTER TABLE subscriptions
  ADD COLUMN IF NOT EXISTS category VARCHAR(40) NULL,
  ADD COLUMN IF NOT EXISTS frequency ENUM('once','monthly') NOT NULL DEFAULT 'monthly';
