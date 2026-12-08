-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Dec 08, 2026 at 09:10 AM
-- Server version: 10.4.32-MariaDB
-- PHP Version: 8.2.12

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `easebank`
--

DELIMITER $$
--
-- Procedures
--
CREATE DEFINER=`root`@`localhost` PROCEDURE `sp_pay_subscription` (IN `p_acc_id` INT, IN `p_sub_id` INT, IN `p_next_due` DATE, IN `p_ref` VARCHAR(20), OUT `p_new_bal` DECIMAL(12,2))   BEGIN
  DECLARE v_bal    DECIMAL(12,2);
  DECLARE v_price  DECIMAL(12,2);
  DECLARE v_name   VARCHAR(100);
  DECLARE v_freq   VARCHAR(10);
  DECLARE v_status VARCHAR(10);

  DECLARE EXIT HANDLER FOR SQLEXCEPTION
  BEGIN
    ROLLBACK;
    RESIGNAL;
  END;

  START TRANSACTION;
  SELECT balance INTO v_bal FROM accounts WHERE acc_id = p_acc_id FOR UPDATE;
  SELECT name, price, frequency, status INTO v_name, v_price, v_freq, v_status
  FROM subscriptions WHERE sub_id = p_sub_id AND acc_id = p_acc_id FOR UPDATE;

  IF v_name IS NULL THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Bill not found.';
  END IF;
  IF v_status = 'paid' THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'BR8: This bill is already paid.';
  END IF;
  IF v_bal < v_price THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'BR3: Insufficient balance.';
  END IF;

  UPDATE accounts SET balance = balance - v_price WHERE acc_id = p_acc_id;
  SET p_new_bal = v_bal - v_price;

  -- Fires trg_transactions_bi (blocks frozen/locked accounts) and trg_transactions_ai (audits payment)
  INSERT INTO transactions (sender_acc_id, receiver_acc_id, amount, status, note)
  VALUES (p_acc_id, NULL, v_price, 'completed', v_name);

  IF v_freq = 'monthly' THEN
    UPDATE subscriptions SET due_date = p_next_due WHERE sub_id = p_sub_id;
  ELSE
    UPDATE subscriptions SET status = 'paid' WHERE sub_id = p_sub_id;
  END IF;

  INSERT INTO biller_payments (acc_id, sub_id, service, amount, reference, next_due)
  VALUES (p_acc_id, p_sub_id, v_name, v_price, p_ref, p_next_due);
  COMMIT;
END$$

CREATE DEFINER=`root`@`localhost` PROCEDURE `sp_record_pin_attempt` (IN `p_acc_id` INT, IN `p_success` TINYINT, OUT `p_status` VARCHAR(20))   BEGIN
  DECLARE v_status   VARCHAR(20);
  DECLARE v_failures INT;

  SELECT status, pin_attempts INTO v_status, v_failures FROM accounts WHERE acc_id = p_acc_id;

  IF v_status = 'locked' THEN
    SET p_status = 'locked';
  ELSEIF p_success = 1 THEN
    UPDATE accounts SET pin_attempts = 0 WHERE acc_id = p_acc_id;
    SET p_status = v_status;
  ELSE
    SET v_failures = LEAST(v_failures + 1, 3);
    IF v_failures >= 3 AND v_status = 'active' THEN
      UPDATE accounts SET pin_attempts = v_failures, status = 'locked' WHERE acc_id = p_acc_id;
      SET p_status = 'locked';
    ELSE
      UPDATE accounts SET pin_attempts = v_failures WHERE acc_id = p_acc_id;
      SET p_status = v_status;
    END IF;
  END IF;
END$$

CREATE DEFINER=`root`@`localhost` PROCEDURE `sp_register_user` (IN `p_name` VARCHAR(150), IN `p_username` VARCHAR(50), IN `p_email` VARCHAR(100), IN `p_contact_no` VARCHAR(15), IN `p_password_hash` VARCHAR(255), IN `p_pin_hash` VARCHAR(255), IN `p_acc_number` VARCHAR(12), OUT `p_user_id` INT, OUT `p_acc_id` INT)   BEGIN
  DECLARE EXIT HANDLER FOR SQLEXCEPTION
  BEGIN
    ROLLBACK;
    RESIGNAL;
  END;

  IF EXISTS (SELECT 1 FROM users WHERE username = p_username OR email = p_email) THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'BR1: Username or email is already taken.';
  END IF;

  START TRANSACTION;
  INSERT INTO users (name, username, password, contact_NO, email)
  VALUES (p_name, p_username, p_password_hash, p_contact_no, p_email);
  SET p_user_id = LAST_INSERT_ID();

  INSERT INTO accounts (user_id, account_number, balance, pin_hash, pin_attempts, status)
  VALUES (p_user_id, p_acc_number, 20500.00, p_pin_hash, 0, 'active');
  SET p_acc_id = LAST_INSERT_ID();
  COMMIT;
END$$

CREATE DEFINER=`root`@`localhost` PROCEDURE `sp_set_account_status` (IN `p_acc_id` INT, IN `p_new_status` VARCHAR(20), OUT `p_old_status` VARCHAR(20))   BEGIN
  SELECT status INTO p_old_status FROM accounts WHERE acc_id = p_acc_id;
  UPDATE accounts
  SET status = p_new_status,
      pin_attempts = IF(p_new_status = 'active', 0, pin_attempts)
  WHERE acc_id = p_acc_id;
END$$

CREATE DEFINER=`root`@`localhost` PROCEDURE `sp_transfer_funds` (IN `p_from_acc` INT, IN `p_to_acc` INT, IN `p_amount` DECIMAL(12,2), OUT `p_txn_id` INT)   BEGIN
  DECLARE v_balance DECIMAL(12,2);
  DECLARE v_rec_status VARCHAR(20);

  DECLARE EXIT HANDLER FOR SQLEXCEPTION
  BEGIN
    ROLLBACK;
    RESIGNAL;
  END;

  IF p_amount IS NULL OR p_amount <= 0 THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'BR4: Transfer amount must be greater than zero.';
  END IF;
  IF p_from_acc = p_to_acc THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'BR5: You cannot send money to your own account.';
  END IF;

  START TRANSACTION;
  SELECT balance INTO v_balance FROM accounts WHERE acc_id = p_from_acc FOR UPDATE;
  IF v_balance < p_amount THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'BR3: Insufficient balance.';
  END IF;

  SELECT status INTO v_rec_status FROM accounts WHERE acc_id = p_to_acc;
  IF v_rec_status IS NULL OR v_rec_status = 'frozen' THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Receiver account cannot receive money right now.';
  END IF;

  -- Fires trg_transactions_bi (blocks frozen/locked/dormant senders!)
  INSERT INTO transactions (sender_acc_id, receiver_acc_id, amount, status)
  VALUES (p_from_acc, p_to_acc, p_amount, 'pending');
  SET p_txn_id = LAST_INSERT_ID();
  COMMIT;
END$$

DELIMITER ;

-- --------------------------------------------------------

--
-- Table structure for table `accounts`
--

CREATE TABLE `accounts` (
  `acc_id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `account_number` varchar(12) NOT NULL,
  `balance` decimal(12,2) NOT NULL DEFAULT 20500.00,
  `pin_hash` varchar(255) DEFAULT NULL,
  `pin_attempts` int(11) NOT NULL DEFAULT 0,
  `status` varchar(20) NOT NULL DEFAULT 'active',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `accounts`
--

INSERT INTO `accounts` (`acc_id`, `user_id`, `account_number`, `balance`, `pin_hash`, `pin_attempts`, `status`, `created_at`) VALUES
(1, 1, '2866057768', 20500.00, NULL, 0, 'dormant', '2026-11-06 03:10:28'),
(5, 5, '4560638342', 20300.00, '$2y$10$zUfSvpAdm1LCh9KVkEEz2OnAC.pKTlqirnenpZGmS01P6..IqPTqK', 0, 'active', '2026-11-06 03:10:28'),
(6, 6, '4237345230', 2700.00, '$2y$10$u4mZr.sTG9sbXwTCMFSk7e7dp5YjJDul2Wgrtyfyw6EaOlKmu.Q2S', 0, 'active', '2026-11-06 03:10:28'),
(7, 7, '1027281540', 20500.00, '$2y$10$Sq543xnGu3Et3UXswAdyduzO.Ly0j7qoADr.s.n.BQGVliAncOnze', 0, 'active', '2026-11-06 03:10:28'),
(8, 8, '7758705595', 58341.50, '$2y$10$AKK4U6Xk2bJX7mT.j.w1sO9aod3MmDsNsbLNek3jvkki9Pr2kbE5W', 0, 'frozen', '2026-11-06 03:23:49'),
(9, 9, '6609489228', 20500.00, '$2y$10$.Ir4HhBd9gmKNopQCt9WAOVhYO0XyVCfSPxXld6zQAhBNQDIXKDEW', 0, 'active', '2026-11-08 09:36:19'),
(10, 10, '4839284912', 27913.00, '$2y$10$uyM5RwBu7XKAHwmBu36e8u9FiWKXzJWB6lDSdYJI.4UhTgc4M0wae', 0, 'active', '2026-11-13 05:15:44'),
(11, 11, '7802680812', 20540.00, '$2y$10$fJ7xQwpqeRTMIgKE.RXmB.GnYhpF0tFnKUAwIEaEd8SkfuG5O9hc.', 0, 'active', '2026-11-28 16:43:51'),
(12, 21, '9450898981', 10500.00, '$2y$12$uXo/LfcYo7/oMHFdiyCAxuyIo6QDWkU9lly7pSIEweLQbZD1Q1iAW', 0, 'active', '2026-12-05 13:03:51'),
(13, 25, '9900365594', 20500.00, NULL, 0, 'active', '2026-12-05 13:51:26'),
(14, 26, '7537366554', 20500.00, '$2y$12$WPM/4jVxq5GmJfca8bIG7.oR8cukMFWrdc/jL8pc9gVbsc.Be1f9G', 0, 'active', '2026-12-05 13:51:32'),
(15, 27, '2538812829', 20500.00, '$2y$12$bR0l6udEF5f8y0aLGe2.nu3OzcAJBqjWXQe0IOhSUl1.6bf/i0Ofu', 0, 'active', '2026-12-06 02:14:26'),
(16, 28, '5795353228', 20411.00, '$2y$12$WzkH.jNQGu3P8ukdVkdz7.jW6uI96ZX6Nmgas9vV73dI6/eMZAfeS', 0, 'active', '2026-12-06 02:15:02'),
(17, 29, '0536334377', 20500.00, '$2y$12$qLWOzv.TMkoX5K48QD3ip..1BoPHH/CvL9JGPl9l.B/21qGRmLw4S', 0, 'active', '2026-12-06 02:42:09'),
(18, 30, '1332980180', 20500.00, '$2y$12$r7xAcuXGZZBfOqa8rwJste1RPVOHt.qewHyszdRAAOug9jnIVmu4.', 0, 'active', '2026-12-06 13:00:50'),
(19, 31, '9874597125', 20019.50, '$2y$12$c8d2qpjk9/c5lQwgTn.aMO5dThLiJH0zEgqoHU.ojkJ6B4DX.usHW', 0, 'active', '2026-12-06 13:11:51'),
(20, 32, '0976402745', 9001.00, '$2y$12$400VGEQFtEjoPhozeNnvuu5PB5Iq4Tya5ZYWhkDBIIA0ihUUTpU0i', 0, 'active', '2026-12-07 07:43:51'),
(21, 33, '7450110233', 10351.00, '$2y$10$GX7Amvzkx4NRvoHREpoDduyEFvivnWrYpBKUtCQEb/Qq8BB9JMWUC', 0, 'active', '2026-12-08 05:36:31'),
(22, 34, '4574724319', 20500.00, '$2y$10$y2jJTEqv7zJ6l0PAUya9ue2fhBoC0VFGdZPTV8dwWrs5tZ0LC.rsy', 0, 'active', '2026-12-08 05:51:31'),
(23, 35, '1750385464', 21251.00, '$2y$10$wb9zH9cLEPtRqlAz99czH.ghbX2nD8ofI8NRFAo5JTz90pQSvg.iC', 0, 'active', '2026-12-08 05:52:08');

-- --------------------------------------------------------

--
-- Table structure for table `activity_log`
--

CREATE TABLE `activity_log` (
  `id` int(11) NOT NULL,
  `user_id` int(11) DEFAULT NULL,
  `action` varchar(40) NOT NULL,
  `detail` varchar(255) DEFAULT NULL,
  `ip` varchar(45) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `activity_log`
--

INSERT INTO `activity_log` (`id`, `user_id`, `action`, `detail`, `ip`, `created_at`) VALUES
(1, 25, 'guest_created', 'Google demo account', '131.226.108.81', '2026-12-05 13:51:26'),
(2, 25, 'login', 'Signed in with Google (demo)', '131.226.108.81', '2026-12-05 13:51:26'),
(3, 26, 'guest_created', 'Google demo account', '131.226.108.81', '2026-12-05 13:51:32'),
(4, 26, 'login', 'Signed in with Google (demo)', '131.226.108.81', '2026-12-05 13:51:32'),
(5, 26, 'logout', 'Signed out', '131.226.108.81', '2026-12-05 13:51:57'),
(6, 8, 'login', 'Signed in', '131.226.108.81', '2026-12-05 13:52:15'),
(7, 8, 'login', 'Signed in', '131.226.108.81', '2026-12-05 13:52:16'),
(8, 26, 'login', 'Signed in with Google (demo)', '131.226.108.81', '2026-12-05 13:57:55'),
(9, 26, 'login', 'Signed in with Google (demo)', '131.226.108.81', '2026-12-05 13:58:39'),
(10, 26, 'login', 'Signed in with Google (demo)', '131.226.108.81', '2026-12-05 14:17:11'),
(11, 26, 'pin_created', NULL, '131.226.108.81', '2026-12-05 14:17:20'),
(12, 26, 'transfer_sent', 'Sent ₱10,000.00 to account ****5595 (waiting for acceptance)', '131.226.108.81', '2026-12-05 14:18:26'),
(13, 26, 'transfer_cancelled', 'Cancelled transfer #16 before it was accepted', '131.226.108.81', '2026-12-05 14:18:42'),
(14, 27, 'guest_created', 'Apple demo account', '131.226.108.81', '2026-12-06 02:14:26'),
(15, 27, 'login', 'Signed in with Apple (demo)', '131.226.108.81', '2026-12-06 02:14:26'),
(16, 27, 'pin_created', NULL, '131.226.108.81', '2026-12-06 02:14:38'),
(17, 28, 'guest_created', 'Google demo account', '131.226.108.81', '2026-12-06 02:15:02'),
(18, 28, 'login', 'Signed in with Google (demo)', '131.226.108.81', '2026-12-06 02:15:02'),
(19, 28, 'pin_created', NULL, '131.226.108.81', '2026-12-06 02:15:11'),
(20, 28, 'checkout_paid', 'Spotify · Premium Student · ₱89.00', '131.226.108.81', '2026-12-06 02:15:38'),
(21, 28, 'account_frozen', 'Payments blocked', '131.226.108.81', '2026-12-06 02:16:09'),
(22, 28, 'account_unfrozen', NULL, '131.226.108.81', '2026-12-06 02:16:20'),
(23, 27, 'transfer_sent', 'Sent ₱1,000.00 to account ****3228 (waiting for acceptance)', '131.226.108.81', '2026-12-06 02:17:35'),
(24, 27, 'transfer_cancelled', 'Cancelled transfer #18 before it was accepted', '131.226.108.81', '2026-12-06 02:18:17'),
(25, 29, 'register', 'Account created', '175.158.242.155', '2026-12-06 02:42:09'),
(26, 27, 'logout', 'Signed out', '131.226.108.81', '2026-12-06 03:16:50'),
(27, 8, 'login', 'Signed in', '131.226.108.81', '2026-12-06 03:17:26'),
(28, 8, 'logout', 'Signed out', '131.226.108.81', '2026-12-06 03:18:17'),
(29, 8, 'login', 'Signed in', '131.226.108.81', '2026-12-06 03:20:01'),
(30, 8, 'password_changed', NULL, '131.226.108.81', '2026-12-06 03:20:38'),
(31, 8, 'logout', 'Signed out', '131.226.108.81', '2026-12-06 03:20:45'),
(32, 8, 'login', 'Signed in', '131.226.108.81', '2026-12-06 03:21:04'),
(33, 28, 'login', 'Signed in with Google (demo)', '131.226.108.81', '2026-12-06 03:21:26'),
(34, 28, 'transfer_sent', 'Sent ₱10,000.00 to account ****5595 (waiting for acceptance)', '131.226.108.81', '2026-12-06 03:23:29'),
(35, 8, 'transfer_accepted', 'Accepted ₱10,000.00', '131.226.108.81', '2026-12-06 03:24:18'),
(36, 28, 'transfer_undone', 'Undid transfer #19 (₱10,000.00 returned to you)', '131.226.108.81', '2026-12-06 03:24:34'),
(37, 8, 'transfer_reversed', 'A transfer of ₱10,000.00 was reversed by the sender', '131.226.108.81', '2026-12-06 03:24:34'),
(38, 30, 'register', 'Account created', '126.209.74.74', '2026-12-06 13:00:50'),
(39, 30, 'login', 'Signed in', '126.209.74.74', '2026-12-06 13:01:16'),
(40, 30, 'logout', 'Signed out', '126.209.74.74', '2026-12-06 13:04:52'),
(41, 31, 'guest_created', 'Google demo account', '131.226.108.81', '2026-12-06 13:11:51'),
(42, 31, 'login', 'Signed in with Google (demo)', '131.226.108.81', '2026-12-06 13:11:51'),
(43, 31, 'pin_created', NULL, '131.226.108.81', '2026-12-06 13:12:01'),
(44, 31, 'checkout_paid', 'Manila Water · Residential water bill · ₱480.50', '131.226.108.81', '2026-12-06 13:12:31'),
(45, 31, 'logout', 'Signed out', '131.226.108.81', '2026-12-06 13:12:38'),
(46, 31, 'login', 'Signed in with Google (demo)', '131.226.108.81', '2026-12-06 13:12:43'),
(47, 31, 'logout', 'Signed out', '131.226.108.81', '2026-12-06 13:12:53'),
(48, 8, 'login', 'Signed in', '131.226.108.81', '2026-12-06 13:13:02'),
(49, 30, 'login', 'Signed in', '126.209.74.74', '2026-12-06 14:20:33'),
(50, 30, 'login', 'Signed in', '126.209.74.74', '2026-12-06 14:20:35'),
(51, 30, 'login', 'Signed in', '103.161.60.207', '2026-12-06 14:20:55'),
(52, 29, 'login', 'Signed in', '124.105.12.67', '2026-12-06 14:26:47'),
(53, 30, 'logout', 'Signed out', '139.135.76.110', '2026-12-06 14:29:20'),
(54, 30, 'login', 'Signed in', '126.209.74.74', '2026-12-06 14:44:26'),
(55, 30, 'logout', 'Signed out', '126.209.74.74', '2026-12-06 15:12:48'),
(56, 30, 'login', 'Signed in', '103.161.60.207', '2026-12-06 15:13:40'),
(57, 30, 'logout', 'Signed out', '139.135.76.110', '2026-12-06 16:12:59'),
(58, 26, 'login', 'Signed in with Google (demo)', '124.106.71.130', '2026-12-07 07:38:01'),
(59, 26, 'logout', 'Signed out', '124.106.71.130', '2026-12-07 07:43:07'),
(60, 32, 'guest_created', 'Google demo account', '124.106.71.130', '2026-12-07 07:43:51'),
(61, 32, 'login', 'Signed in with Google (demo)', '124.106.71.130', '2026-12-07 07:43:51'),
(62, 32, 'login', 'Signed in with Google (demo)', '124.106.71.130', '2026-12-07 07:43:52'),
(63, 32, 'login', 'Signed in with Google (demo)', '124.106.71.130', '2026-12-07 07:44:05'),
(64, 32, 'pin_created', NULL, '124.106.71.130', '2026-12-07 07:44:19'),
(65, 32, 'logout', 'Signed out', '124.106.71.130', '2026-12-07 07:48:44'),
(66, 32, 'login', 'Signed in with Google (demo)', '124.106.71.130', '2026-12-07 07:49:01'),
(67, 32, 'login', 'Signed in with Google (demo)', '124.106.71.130', '2026-12-07 07:49:04'),
(68, 32, 'checkout_paid', 'Globe Telecom · Postpaid Plan 1499 · ₱1,499.00', '124.106.71.130', '2026-12-07 07:50:04'),
(69, 32, 'transfer_sent', 'Sent ₱10,000.00 to account ****5595 (waiting for acceptance)', '124.106.71.130', '2026-12-07 07:51:49'),
(70, 32, 'transfer_cancelled', 'Cancelled transfer #22 before it was accepted', '124.106.71.130', '2026-12-07 07:52:04'),
(71, 32, 'transfer_sent', 'Sent ₱10,000.00 to account ****5595 (waiting for acceptance)', '124.106.71.130', '2026-12-07 07:52:24'),
(72, 32, 'logout', 'Signed out', '124.106.71.130', '2026-12-07 07:52:30'),
(73, 8, 'login', 'Signed in', '124.106.71.130', '2026-12-07 07:52:44'),
(74, 8, 'transfer_accepted', 'Accepted ₱10,000.00', '124.106.71.130', '2026-12-07 07:53:00'),
(75, 33, 'guest_created', 'Google demo account', '::1', '2026-12-08 05:36:31'),
(76, 33, 'login', 'Signed in with Google (demo)', '::1', '2026-12-08 05:36:32'),
(77, 33, 'pin_created', NULL, '::1', '2026-12-08 05:36:38'),
(78, 33, 'checkout_paid', 'Spotify · Premium Individual · ₱149.00', '::1', '2026-12-08 05:36:55'),
(79, 33, 'transfer_sent', 'Sent ₱10,000.00 to ****5595 (Txn #25)', '::1', '2026-12-08 05:37:34'),
(80, 33, 'transfer_sent', 'Sent ₱10,000.00 to ****5595 (Txn #26)', '::1', '2026-12-08 05:37:46'),
(81, 33, 'transfer_cancelled', 'Cancelled transfer #25 before it was accepted', '::1', '2026-12-08 05:37:56'),
(82, 33, 'logout', 'Signed out', '::1', '2026-12-08 05:37:58'),
(83, 8, 'login', 'Signed in', '::1', '2026-12-08 05:38:14'),
(84, 8, 'transfer_accepted', 'Accepted ₱10,000.00', '::1', '2026-12-08 05:38:18'),
(85, 8, 'logout', 'Signed out', '::1', '2026-12-08 05:46:47'),
(86, 8, 'login', 'Signed in', '::1', '2026-12-08 05:48:01'),
(87, 8, 'transfer_sent', 'Sent ₱1,000.00 to ****7125 (Txn #27)', '::1', '2026-12-08 05:49:00'),
(88, 34, 'guest_created', 'Google demo account', '::1', '2026-12-08 05:51:31'),
(89, 34, 'login', 'Signed in with Google (demo)', '::1', '2026-12-08 05:51:31'),
(90, 34, 'pin_created', NULL, '::1', '2026-12-08 05:51:37'),
(91, 34, 'logout', 'Signed out', '::1', '2026-12-08 05:52:03'),
(92, 35, 'guest_created', 'Google demo account', '::1', '2026-12-08 05:52:08'),
(93, 35, 'login', 'Signed in with Google (demo)', '::1', '2026-12-08 05:52:08'),
(94, 35, 'pin_created', NULL, '::1', '2026-12-08 05:52:13'),
(95, 35, 'checkout_paid', 'Netflix · Basic · ₱249.00', '::1', '2026-12-08 05:52:22'),
(96, 8, 'transfer_sent', 'Sent ₱1,000.00 to ****5464 (Txn #29)', '::1', '2026-12-08 05:53:02'),
(97, 35, 'transfer_accepted', 'Accepted ₱1,000.00', '::1', '2026-12-08 05:54:26'),
(98, 8, 'account_frozen', 'Payments blocked', '::1', '2026-12-08 06:01:28');

-- --------------------------------------------------------

--
-- Table structure for table `biller_payments`
--

CREATE TABLE `biller_payments` (
  `id` int(11) NOT NULL,
  `acc_id` int(11) NOT NULL,
  `sub_id` int(11) NOT NULL,
  `service` varchar(100) NOT NULL,
  `amount` decimal(12,2) NOT NULL,
  `reference` varchar(20) NOT NULL,
  `next_due` date DEFAULT NULL,
  `paid_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `biller_payments`
--

INSERT INTO `biller_payments` (`id`, `acc_id`, `sub_id`, `service`, `amount`, `reference`, `next_due`, `paid_at`) VALUES
(1, 8, 1, 'Spotify', 89.00, 'EBE258E3B4', '2026-12-08', '2026-11-08 14:19:29'),
(2, 8, 2, 'Netflix', 549.00, 'EB1531007A', '2026-12-08', '2026-11-08 14:23:54'),
(3, 10, 3, 'Spotify', 249.00, 'EBA2EE49FA', '2026-12-13', '2026-11-13 05:17:06'),
(4, 10, 3, 'Spotify', 249.00, 'EB864F2A8A', '2027-01-13', '2026-11-13 05:19:01'),
(5, 10, 3, 'Spotify', 89.00, 'EBF37D157C', '2026-12-13', '2026-11-13 05:19:42'),
(6, 8, 4, 'Manila Water', 480.50, 'EB85FCFD1B', '2026-12-29', '2026-11-28 19:01:49'),
(7, 16, 5, 'Spotify', 89.00, 'EB0AF3699D', '2027-01-06', '2026-12-06 02:15:38'),
(8, 19, 6, 'Manila Water', 480.50, 'EB68011B76', '2027-01-06', '2026-12-06 13:12:31'),
(9, 20, 7, 'Globe Telecom', 1499.00, 'EBE6A01447', '2027-01-07', '2026-12-07 07:50:04'),
(10, 21, 8, 'Spotify', 149.00, 'EBF31935BD', '2027-01-08', '2026-12-08 05:36:55'),
(11, 23, 9, 'Netflix', 249.00, 'EB606408DB', '2027-01-08', '2026-12-08 05:52:22');

-- --------------------------------------------------------

--
-- Table structure for table `checkout_sessions`
--

CREATE TABLE `checkout_sessions` (
  `token` char(32) NOT NULL,
  `acc_id` int(11) NOT NULL,
  `provider` varchar(30) NOT NULL,
  `plan_id` varchar(30) NOT NULL,
  `plan_name` varchar(60) NOT NULL,
  `amount` decimal(12,2) NOT NULL,
  `status` enum('created','paid','cancelled') NOT NULL DEFAULT 'created',
  `reference` varchar(20) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `checkout_sessions`
--

INSERT INTO `checkout_sessions` (`token`, `acc_id`, `provider`, `plan_id`, `plan_name`, `amount`, `status`, `reference`, `created_at`) VALUES
('0c998f1fd0a417f851649040f50f8283', 21, 'spotify', 'individual', 'Premium Individual', 149.00, 'paid', 'EBF31935BD', '2026-12-08 05:36:52'),
('100cf50d03616fed35731bdeb6a1bbfb', 20, 'globe', 'p1499', 'Postpaid Plan 1499', 1499.00, 'paid', 'EBE6A01447', '2026-12-07 07:49:50'),
('2b7a1b3d907a46a7e4da514c21dc9e1c', 16, 'spotify', 'student', 'Premium Student', 89.00, 'paid', 'EB0AF3699D', '2026-12-06 02:15:32'),
('3cd653203e811aa7442d2a758bd64260', 23, 'netflix', 'basic', 'Basic', 249.00, 'paid', 'EB606408DB', '2026-12-08 05:52:19'),
('416e849619ed340ecfba77b1e44af637', 19, 'manila_water', 'residential', 'Residential water bill', 480.50, 'paid', 'EB68011B76', '2026-12-06 13:12:26'),
('4290f7abb87477347010e2e8dd4ffd5d', 8, 'manila_water', 'residential', 'Residential water bill', 480.50, 'paid', 'EB85FCFD1B', '2026-11-28 19:01:42'),
('72e126bf7bd39f96e450f0210f56f935', 8, 'spotify', 'student', 'Premium Student', 89.00, 'paid', 'EBE258E3B4', '2026-11-08 14:19:22'),
('a6ac50a1b37ce1aae5e505815c2c3483', 8, 'netflix', 'premium', 'Premium', 549.00, 'paid', 'EB1531007A', '2026-11-08 14:23:43'),
('b3a7dae2bc4f31877ab6f29a09d925b5', 10, 'spotify', 'family', 'Premium Family', 249.00, 'paid', 'EBA2EE49FA', '2026-11-13 05:16:57'),
('d0f71fd2083fef4edc074cb930ed4455', 10, 'spotify', 'student', 'Premium Student', 89.00, 'paid', 'EBF37D157C', '2026-11-13 05:19:38');

-- --------------------------------------------------------

--
-- Table structure for table `login_attempts`
--

CREATE TABLE `login_attempts` (
  `id` int(11) NOT NULL,
  `ip` varchar(45) NOT NULL,
  `username` varchar(50) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `subscriptions`
--

CREATE TABLE `subscriptions` (
  `sub_id` int(11) NOT NULL,
  `acc_id` int(11) NOT NULL,
  `name` varchar(100) NOT NULL,
  `price` decimal(12,2) NOT NULL,
  `due_date` date NOT NULL,
  `status` enum('unpaid','paid') NOT NULL DEFAULT 'unpaid',
  `category` varchar(40) DEFAULT NULL,
  `frequency` enum('once','monthly') NOT NULL DEFAULT 'monthly',
  `app_url` varchar(255) DEFAULT NULL,
  `provider` varchar(30) DEFAULT NULL,
  `plan` varchar(60) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `subscriptions`
--

INSERT INTO `subscriptions` (`sub_id`, `acc_id`, `name`, `price`, `due_date`, `status`, `category`, `frequency`, `app_url`, `provider`, `plan`) VALUES
(1, 8, 'Spotify', 89.00, '2026-12-08', 'unpaid', 'Subscription', 'monthly', NULL, 'spotify', 'Premium Student'),
(2, 8, 'Netflix', 549.00, '2026-12-08', 'unpaid', 'Subscription', 'monthly', NULL, 'netflix', 'Premium'),
(3, 10, 'Spotify', 89.00, '2026-12-13', 'unpaid', 'Subscription', 'monthly', NULL, 'spotify', 'Premium Student'),
(4, 8, 'Manila Water', 480.50, '2026-12-29', 'unpaid', 'Utilities', 'monthly', NULL, 'manila_water', 'Residential water bill'),
(5, 16, 'Spotify', 89.00, '2027-01-06', 'unpaid', 'Subscription', 'monthly', NULL, 'spotify', 'Premium Student'),
(6, 19, 'Manila Water', 480.50, '2027-01-06', 'unpaid', 'Utilities', 'monthly', NULL, 'manila_water', 'Residential water bill'),
(7, 20, 'Globe Telecom', 1499.00, '2027-01-07', 'unpaid', 'Internet & Postpaid', 'monthly', NULL, 'globe', 'Postpaid Plan 1499'),
(8, 21, 'Spotify', 149.00, '2027-01-08', 'unpaid', 'Subscription', 'monthly', NULL, 'spotify', 'Premium Individual'),
(9, 23, 'Netflix', 249.00, '2027-01-08', 'unpaid', 'Subscription', 'monthly', NULL, 'netflix', 'Basic');

-- --------------------------------------------------------

--
-- Table structure for table `transactions`
--

CREATE TABLE `transactions` (
  `id` int(11) NOT NULL,
  `sender_acc_id` int(11) NOT NULL,
  `receiver_acc_id` int(11) DEFAULT NULL,
  `amount` decimal(12,2) NOT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `status` enum('pending','completed','declined','reversed') NOT NULL DEFAULT 'pending',
  `note` varchar(100) DEFAULT NULL,
  `completed_at` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `transactions`
--

INSERT INTO `transactions` (`id`, `sender_acc_id`, `receiver_acc_id`, `amount`, `created_at`, `status`, `note`, `completed_at`) VALUES
(1, 5, 6, 200.00, '2026-11-05 16:07:38', 'completed', NULL, NULL),
(2, 5, 6, 200.00, '2026-11-05 16:10:05', 'completed', NULL, NULL),
(3, 8, NULL, 89.00, '2026-11-08 14:19:29', 'completed', 'Spotify · Premium Student', NULL),
(4, 8, NULL, 549.00, '2026-11-08 14:23:54', 'completed', 'Netflix · Premium', NULL),
(5, 10, NULL, 249.00, '2026-11-13 05:17:06', 'completed', 'Spotify · Premium Family', NULL),
(6, 10, NULL, 249.00, '2026-11-13 05:19:01', 'completed', 'Spotify', NULL),
(7, 10, NULL, 89.00, '2026-11-13 05:19:42', 'completed', 'Spotify · Premium Student', NULL),
(8, 10, 6, 2000.00, '2026-11-13 05:25:41', 'completed', NULL, NULL),
(9, 6, 10, 20000.00, '2026-11-13 05:26:41', 'completed', NULL, NULL),
(10, 10, 8, 10000.00, '2026-11-13 05:29:12', 'completed', NULL, NULL),
(11, 8, 11, 10.00, '2026-11-28 17:26:41', 'completed', NULL, NULL),
(12, 8, 11, 10.00, '2026-11-28 17:34:12', 'completed', NULL, NULL),
(13, 8, NULL, 480.50, '2026-11-28 19:01:49', 'completed', 'Manila Water · Residential water bill', NULL),
(14, 8, 11, 20.00, '2026-11-28 19:12:37', 'completed', NULL, NULL),
(15, 12, 8, 10000.00, '2026-12-05 13:20:23', 'completed', NULL, '2026-12-05 13:21:42'),
(16, 14, 8, 10000.00, '2026-12-05 14:18:26', 'reversed', NULL, NULL),
(17, 16, NULL, 89.00, '2026-12-06 02:15:38', 'completed', 'Spotify · Premium Student', NULL),
(18, 15, 16, 1000.00, '2026-12-06 02:17:35', 'reversed', NULL, NULL),
(19, 16, 8, 10000.00, '2026-12-06 03:23:29', 'reversed', NULL, '2026-12-06 03:24:18'),
(20, 19, NULL, 480.50, '2026-12-06 13:12:31', 'completed', 'Manila Water · Residential water bill', NULL),
(21, 20, NULL, 1499.00, '2026-12-07 07:50:04', 'completed', 'Globe Telecom · Postpaid Plan 1499', NULL),
(22, 20, 8, 10000.00, '2026-12-07 07:51:49', 'reversed', NULL, NULL),
(23, 20, 8, 10000.00, '2026-12-07 07:52:24', 'completed', NULL, '2026-12-07 07:53:00'),
(24, 21, NULL, 149.00, '2026-12-08 05:36:55', 'completed', 'Spotify · Premium Individual', NULL),
(25, 21, 8, 10000.00, '2026-12-08 05:37:34', 'reversed', NULL, NULL),
(26, 21, 8, 10000.00, '2026-12-08 05:37:46', 'completed', NULL, '2026-12-08 13:38:18'),
(27, 8, 19, 1000.00, '2026-12-08 05:49:00', 'pending', NULL, NULL),
(28, 23, NULL, 249.00, '2026-12-08 05:52:22', 'completed', 'Netflix · Basic', NULL),
(29, 8, 23, 1000.00, '2026-12-08 05:53:02', 'completed', NULL, '2026-12-08 13:54:26');

-- --------------------------------------------------------

--
-- Table structure for table `users`
--

CREATE TABLE `users` (
  `user_ID` int(11) NOT NULL,
  `name` varchar(150) NOT NULL,
  `username` varchar(50) NOT NULL,
  `password` varchar(255) NOT NULL,
  `contact_NO` varchar(15) NOT NULL,
  `email` varchar(100) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `users`
--

INSERT INTO `users` (`user_ID`, `name`, `username`, `password`, `contact_NO`, `email`) VALUES
(1, 'Nathaniel', 'Naric', '$2y$10$jYzALvGrKVwlbks87E4CGegHnCRem5IvPnxGRprCGqMOr7S7Xqi1a', '0919', 'na@gmail.com'),
(5, 'Ricacho', 'nath123', '$2y$10$0ZDZRJnGcb2omYjVB1zzBOFXU0/R20Rgy/BmvWQFXHnQCsXvG8vIS', '09', 'ricacho@gmail.com'),
(6, 'Orano', 'yuri', '$2y$10$LACazkj66UliMLhYIxJ4ZuPFt.zFBbuKPWoXPtCT2YUhqBB/N6DQG', '09', 'euri@gmail.com'),
(7, 'spokarling', 'spok', '$2y$10$TjAsQ71o7qY8J7YSITmcy.qig6AvN6tBKHcNQWlSLV7rFwMWoL77C', '1020102', 'spo@gmail.com'),
(8, 'rjean', 'rjean', '$2y$12$LfIs9ybbTOAUaFca6L0InOdnROyR5LdNm5zoFtqHjVQ9EDtFGoo2y', '0911111111', 'rjean.v1@gmail.com'),
(9, 'beepo', 'beepo', '$2y$10$LzADBwNpvKjhiPsQjZ5oue3hTIhM/VlI46E9b7y.QD0sF.zIh74Ju', '096423445567', 'beepo@gmail.com'),
(10, 'Nathaniel Ricacho', 'yawaers', '$2y$10$P9RHzCqDyEN4lWjSYrvqwuywah/oy5ZrsS.m/bUVZTIdGgIytoCgi', '091984394', 'yowa@gmail.com'),
(11, 'sample', 'sample', '$2y$10$Kcy10C29JAGNjX4krto5uubFbIjh8KNbT4g8lIbNEGxbpjBCW3vGi', '096423445567', 'sample@gmail.com'),
(21, 'Nathaniel R.', 'google-nathaniel', '$2y$12$6WoE5Z2C5nco/KvzzgZ79eJSWohJtU8lJ.9r.N.BDlc11P5HZvpNO', '', 'nathaniel@gmail.com'),
(25, 'Nathaniel R.', 'google-nathaniel-c9373e70', '$2y$12$p42L6Ol6gdJ6mlmZ0ogD/OVAX5UeNWZgEHdd0vJTxt2JDq.XHL90W', '', 'google-nathaniel-c9373e70@guest.invalid'),
(26, 'Nathaniel R.', 'google-nathaniel-455650a3', '$2y$12$vZD.AveZ991J2WyneWmj2escfwkgFLn2QUNsn2Fy/puPEWOLzrCAW', '', 'google-nathaniel-455650a3@guest.invalid'),
(27, 'Nathaniel R.', 'apple-nathaniel-34f5dfca', '$2y$12$t6nHVrCgiBzRSVefD0.fFOXAN77.ljphRcrUT1dfKzkNfQJuTakL2', '', 'apple-nathaniel-34f5dfca@guest.invalid'),
(28, 'Beepo B.', 'google-beepo-d7baf9cc', '$2y$12$KgD8icgc4UAyhoCmqwuD.OJ5AezFcNJOMr6gAu.x3w1y7gbgk0fZq', '', 'google-beepo-d7baf9cc@guest.invalid'),
(29, 'Okinawa Japan', 'okinawa', '$2y$12$GqnBaaWBVTVwhVsh7DYSb.lIaeuSKah01zlF07QyVuYCWuoJ0TKMO', '09123456789', 'okinawa@gmail.com'),
(30, 'jobalo kagudal', 'jobalo', '$2y$12$Pw/2PeJ1QQyWUtnmpq2Kb.7YNfy3ZzjHxHGhET.cYi0iGbrVtEJM6', '0985236741', 'jobalo@gmail.com'),
(31, 'Beepo B.', 'google-beepo-24d34173', '$2y$12$3dALak/coNaT1Mh5GzmRH.IiK.ZFQpSOPJX5bHMAuajgzLKMevu1q', '', 'google-beepo-24d34173@guest.invalid'),
(32, 'Beepo B.', 'google-beepo-2ca62a49', '$2y$12$RPAXRGmUs4Ki8zV7vIpzk.1suTBjEbE7fpuhGOtrPaM/rAXWirSc.', '', 'google-beepo-2ca62a49@guest.invalid'),
(33, 'Beepo B.', 'google-beepo-2c126654', '$2y$10$3VSKlSINCS.MFPyXefFPpu7ogM5vNVR/aR.qVFsikn29pIlpWIg2O', '', 'google-beepo-2c126654@guest.invalid'),
(34, 'Beepo B.', 'google-beepo-1ee7ee24', '$2y$10$eMTnwgdtP0ChgYA0o9lK9eSG4qiMVjSAYvS133E9M9ZSUJdrSeoZW', '', 'google-beepo-1ee7ee24@guest.invalid'),
(35, 'Nathaniel R.', 'google-nathaniel-db1fb877', '$2y$10$REtKZnR3Ux8AwyESK5fJUuANqHtWYKyKG0NBD7PDQVTLs.Ys0.JnG', '', 'google-nathaniel-db1fb877@guest.invalid');

--
-- Indexes for dumped tables
--

--
-- Indexes for table `accounts`
--
ALTER TABLE `accounts`
  ADD PRIMARY KEY (`acc_id`),
  ADD UNIQUE KEY `account_number` (`account_number`),
  ADD UNIQUE KEY `uq_account_number` (`account_number`),
  ADD KEY `user_id` (`user_id`);

--
-- Indexes for table `activity_log`
--
ALTER TABLE `activity_log`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_user` (`user_id`),
  ADD KEY `idx_created` (`created_at`);

--
-- Indexes for table `biller_payments`
--
ALTER TABLE `biller_payments`
  ADD PRIMARY KEY (`id`),
  ADD KEY `sub_id` (`sub_id`),
  ADD KEY `acc_id` (`acc_id`);

--
-- Indexes for table `checkout_sessions`
--
ALTER TABLE `checkout_sessions`
  ADD PRIMARY KEY (`token`),
  ADD KEY `acc_id` (`acc_id`),
  ADD KEY `reference` (`reference`);

--
-- Indexes for table `login_attempts`
--
ALTER TABLE `login_attempts`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_ip` (`ip`,`created_at`),
  ADD KEY `idx_username` (`username`,`created_at`);

--
-- Indexes for table `subscriptions`
--
ALTER TABLE `subscriptions`
  ADD PRIMARY KEY (`sub_id`);

--
-- Indexes for table `transactions`
--
ALTER TABLE `transactions`
  ADD PRIMARY KEY (`id`),
  ADD KEY `sender_acc_id` (`sender_acc_id`),
  ADD KEY `receiver_acc_id` (`receiver_acc_id`);

--
-- Indexes for table `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`user_ID`),
  ADD UNIQUE KEY `username` (`username`),
  ADD UNIQUE KEY `email` (`email`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `accounts`
--
ALTER TABLE `accounts`
  MODIFY `acc_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=24;

--
-- AUTO_INCREMENT for table `activity_log`
--
ALTER TABLE `activity_log`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=99;

--
-- AUTO_INCREMENT for table `biller_payments`
--
ALTER TABLE `biller_payments`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=12;

--
-- AUTO_INCREMENT for table `login_attempts`
--
ALTER TABLE `login_attempts`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `subscriptions`
--
ALTER TABLE `subscriptions`
  MODIFY `sub_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=10;

--
-- AUTO_INCREMENT for table `transactions`
--
ALTER TABLE `transactions`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=30;

--
-- AUTO_INCREMENT for table `users`
--
ALTER TABLE `users`
  MODIFY `user_ID` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=36;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `accounts`
--
ALTER TABLE `accounts`
  ADD CONSTRAINT `accounts_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_ID`);

--
-- Constraints for table `transactions`
--
ALTER TABLE `transactions`
  ADD CONSTRAINT `transactions_ibfk_1` FOREIGN KEY (`sender_acc_id`) REFERENCES `accounts` (`acc_id`),
  ADD CONSTRAINT `transactions_ibfk_2` FOREIGN KEY (`receiver_acc_id`) REFERENCES `accounts` (`acc_id`);
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
