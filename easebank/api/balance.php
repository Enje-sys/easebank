<?php
require_once __DIR__ . '/session.php';
header('Cache-Control: no-store');
header('Content-Type: application/json');
require_once __DIR__ . '/../db.php';

$accId = $_SESSION['acc_id'] ?? null;
if (!$accId) {
    echo json_encode(['success' => false, 'message' => 'Please log in.']);
    exit;
}

$stmt = $conn->prepare('SELECT a.balance, a.account_number, a.pin_hash, a.status, u.name FROM accounts a JOIN users u ON u.user_ID = a.user_id WHERE a.acc_id = ?');
$stmt->bind_param('i', $accId);
$stmt->execute();
$account = $stmt->get_result()->fetch_assoc();

if (!$account) {
    echo json_encode(['success' => false, 'message' => 'Account not found.']);
    exit;
}

echo json_encode(['success' => true, 'balance' => $account['balance'],
                  'account_number' => $account['account_number'], 'name' => $account['name'],
                  'needs_pin' => empty($account['pin_hash']), 'status' => $account['status']]);
