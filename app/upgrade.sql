-- ============ PART 1: run this first (new tables) ============
CREATE TABLE IF NOT EXISTS activity_log (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NULL,
  action VARCHAR(40) NOT NULL,
  detail VARCHAR(255) NULL,
  ip VARCHAR(45) NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_user (user_id),
  KEY idx_created (created_at)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS login_attempts (
  id INT AUTO_INCREMENT PRIMARY KEY,
  ip VARCHAR(45) NOT NULL,
  username VARCHAR(50) NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_ip (ip, created_at),
  KEY idx_username (username, created_at)
) ENGINE=InnoDB;

-- ============ PART 2: run this second (relationships and data rules) ============
-- remove rows that point to something that no longer exists, so the links can be created
DELETE FROM accounts WHERE user_id NOT IN (SELECT user_ID FROM users);
DELETE FROM subscriptions WHERE acc_id NOT IN (SELECT acc_id FROM accounts);
DELETE FROM transactions WHERE sender_acc_id NOT IN (SELECT acc_id FROM accounts);
UPDATE transactions SET receiver_acc_id = NULL WHERE receiver_acc_id IS NOT NULL AND receiver_acc_id NOT IN (SELECT acc_id FROM accounts);
DELETE FROM biller_payments WHERE acc_id NOT IN (SELECT acc_id FROM accounts);
DELETE FROM checkout_sessions WHERE acc_id NOT IN (SELECT acc_id FROM accounts);
ALTER TABLE biller_payments MODIFY sub_id INT NULL;
UPDATE biller_payments SET sub_id = NULL WHERE sub_id IS NOT NULL AND sub_id NOT IN (SELECT sub_id FROM subscriptions);

ALTER TABLE accounts
  ADD CONSTRAINT fk_accounts_user FOREIGN KEY (user_id) REFERENCES users (user_ID) ON DELETE CASCADE;
ALTER TABLE transactions
  ADD CONSTRAINT fk_tx_sender   FOREIGN KEY (sender_acc_id)   REFERENCES accounts (acc_id) ON DELETE CASCADE,
  ADD CONSTRAINT fk_tx_receiver FOREIGN KEY (receiver_acc_id) REFERENCES accounts (acc_id) ON DELETE SET NULL;
ALTER TABLE subscriptions
  ADD CONSTRAINT fk_sub_account FOREIGN KEY (acc_id) REFERENCES accounts (acc_id) ON DELETE CASCADE;
ALTER TABLE biller_payments
  ADD CONSTRAINT fk_bp_account FOREIGN KEY (acc_id) REFERENCES accounts (acc_id) ON DELETE CASCADE,
  ADD CONSTRAINT fk_bp_sub     FOREIGN KEY (sub_id) REFERENCES subscriptions (sub_id) ON DELETE SET NULL;
ALTER TABLE checkout_sessions
  ADD CONSTRAINT fk_co_account FOREIGN KEY (acc_id) REFERENCES accounts (acc_id) ON DELETE CASCADE;
ALTER TABLE activity_log
  ADD CONSTRAINT fk_log_user FOREIGN KEY (user_id) REFERENCES users (user_ID) ON DELETE SET NULL;

-- the database itself refuses a negative balance or a zero / negative amount
ALTER TABLE accounts     ADD CONSTRAINT chk_balance CHECK (balance >= 0);
ALTER TABLE transactions ADD CONSTRAINT chk_amount  CHECK (amount > 0);

-- ============ PART 3: undo window (run this too) ============
ALTER TABLE transactions ADD COLUMN completed_at DATETIME NULL DEFAULT NULL;
