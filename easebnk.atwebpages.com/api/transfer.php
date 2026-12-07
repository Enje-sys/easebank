<?php
require_once __DIR__ . '/session.php';
header('Cache-Control: no-store');
header('Content-Type: application/json');
require_once __DIR__ . '/../db.php';

function fail($m) { echo json_encode(['success' => false, 'message' => $m]); exit; }

$userId    = $_SESSION['user_id'] ?? null;
$senderAcc = (int)($_SESSION['acc_id'] ?? 0);
if (!$userId || !$senderAcc) fail('Please log in.');

$number = trim($_POST['account_number'] ?? '');
$pin    = $_POST['pin'] ?? '';
$amount = round((float)($_POST['amount'] ?? 0), 2);

if (!preg_match('/^\d{10}$/', $number) || !preg_match('/^\d{4}$/', $pin)) fail('Check the details and try again.');
if ($amount <= 0 || $amount > 1000000) fail('Enter a valid amount.');

// Sender checks: account status and PIN (3 wrong tries lock it for 15 minutes)
$err = check_pin($conn, $senderAcc, $pin);
if ($err) fail($err);
$stmt = $conn->prepare('SELECT balance FROM accounts WHERE acc_id = ?');
$stmt->bind_param('i', $senderAcc);
$stmt->execute();
$me = $stmt->get_result()->fetch_assoc();
if (!$me) fail('Account not found.');

// Receiver
$stmt = $conn->prepare('SELECT acc_id, status FROM accounts WHERE account_number = ?');
$stmt->bind_param('s', $number);
$stmt->execute();
$rec = $stmt->get_result()->fetch_assoc();
if (!$rec || (int)$rec['acc_id'] === $senderAcc) fail('Account not found.');
if ($rec['status'] === 'frozen') fail('This account cannot receive money right now.');

if ((float)$me['balance'] < $amount) fail('Insufficient balance.');

// Create the pending transfer (money moves when the receiver accepts)
$receiverAcc = (int)$rec['acc_id'];
$stmt = $conn->prepare("INSERT INTO transactions (sender_acc_id, receiver_acc_id, amount, status) VALUES (?, ?, ?, 'pending')");
$stmt->bind_param('iid', $senderAcc, $receiverAcc, $amount);
$stmt->execute();

log_activity($conn, $userId, 'transfer_sent', 'Sent ₱' . number_format($amount, 2) . ' to account ****' . substr($number, -4) . ' (waiting for acceptance)');
echo json_encode(['success' => true, 'message' => 'Transfer sent. Waiting for the receiver to accept.']);
