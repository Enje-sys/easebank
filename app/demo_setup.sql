USE easebank;

-- 1) new accounts start with 20,500 pesos
ALTER TABLE accounts MODIFY balance DECIMAL(12,2) NOT NULL DEFAULT 20500.00;
-- Existing test accounts keep their old balance. To give ALL of them 20,500, run this line too:
-- UPDATE accounts SET balance = 20500.00;

-- 2) optional link to the provider's app/website for each bill
ALTER TABLE subscriptions ADD COLUMN IF NOT EXISTS app_url VARCHAR(255) NULL;

-- 3) what the demo partner app "receives" when a bill is paid
CREATE TABLE IF NOT EXISTS biller_payments (
  id INT AUTO_INCREMENT PRIMARY KEY,
  acc_id INT NOT NULL,
  sub_id INT NOT NULL,
  service VARCHAR(100) NOT NULL,
  amount DECIMAL(12,2) NOT NULL,
  reference VARCHAR(20) NOT NULL,
  next_due DATE NULL,
  paid_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX (sub_id), INDEX (acc_id)
) ENGINE=InnoDB;
