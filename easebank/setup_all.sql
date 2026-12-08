USE 4805397_easebank;
ALTER TABLE users ENGINE=InnoDB;
ALTER TABLE accounts ENGINE=InnoDB;
ALTER TABLE transactions ENGINE=InnoDB;
ALTER TABLE accounts
  ADD COLUMN IF NOT EXISTS pin_hash VARCHAR(255) NULL,
  ADD COLUMN IF NOT EXISTS pin_attempts INT NOT NULL DEFAULT 0,
  ADD COLUMN IF NOT EXISTS status ENUM('active','dormant','frozen') NOT NULL DEFAULT 'active',
  ADD COLUMN IF NOT EXISTS created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP;
ALTER TABLE accounts ADD UNIQUE INDEX IF NOT EXISTS uq_account_number (account_number);
ALTER TABLE transactions
  MODIFY status ENUM('pending','completed','declined','reversed') NOT NULL DEFAULT 'pending',
  ADD COLUMN IF NOT EXISTS created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP;
CREATE TABLE IF NOT EXISTS subscriptions (
  sub_id INT AUTO_INCREMENT PRIMARY KEY, acc_id INT NOT NULL, name VARCHAR(100) NOT NULL,
  price DECIMAL(12,2) NOT NULL, due_date DATE NOT NULL, status ENUM('unpaid','paid') NOT NULL DEFAULT 'unpaid'
) ENGINE=InnoDB;
ALTER TABLE transactions MODIFY receiver_acc_id INT NULL, ADD COLUMN IF NOT EXISTS note VARCHAR(100) NULL;
ALTER TABLE subscriptions
  ADD COLUMN IF NOT EXISTS category VARCHAR(40) NULL,
  ADD COLUMN IF NOT EXISTS frequency ENUM('once','monthly') NOT NULL DEFAULT 'monthly';
ALTER TABLE accounts MODIFY balance DECIMAL(12,2) NOT NULL DEFAULT 20500.00;
ALTER TABLE subscriptions ADD COLUMN IF NOT EXISTS app_url VARCHAR(255) NULL;
CREATE TABLE IF NOT EXISTS biller_payments (
  id INT AUTO_INCREMENT PRIMARY KEY, acc_id INT NOT NULL, sub_id INT NOT NULL, service VARCHAR(100) NOT NULL,
  amount DECIMAL(12,2) NOT NULL, reference VARCHAR(20) NOT NULL, next_due DATE NULL,
  paid_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, INDEX (sub_id), INDEX (acc_id)
) ENGINE=InnoDB;
ALTER TABLE subscriptions ADD COLUMN IF NOT EXISTS provider VARCHAR(30) NULL, ADD COLUMN IF NOT EXISTS plan VARCHAR(60) NULL;
CREATE TABLE IF NOT EXISTS checkout_sessions (
  token CHAR(32) PRIMARY KEY, acc_id INT NOT NULL, provider VARCHAR(30) NOT NULL, plan_id VARCHAR(30) NOT NULL,
  plan_name VARCHAR(60) NOT NULL, amount DECIMAL(12,2) NOT NULL,
  status ENUM('created','paid','cancelled') NOT NULL DEFAULT 'created', reference VARCHAR(20) NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, INDEX (acc_id), INDEX (reference)
) ENGINE=InnoDB;
-- Delete the next line if you want to keep current balances:
UPDATE accounts SET balance = 20500.00;
