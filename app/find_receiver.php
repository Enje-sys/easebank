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

$number = trim($_POST['account_number'] ?? '');
if ($number === '') {
    echo json_encode(['success' => false, 'message' => 'Please enter an account number.']);
    exit;
}

$now = time();
$_SESSION['lk'] = array_values(array_filter($_SESSION['lk'] ?? [], fn($t) => $now - $t < 300));
if (count($_SESSION['lk']) >= 15) {
    echo json_encode(['success' => false, 'message' => 'Too many lookups. Please wait a few minutes.']);
    exit;
}
$_SESSION['lk'][] = $now;

$stmt = $conn->prepare('SELECT a.acc_id, u.name FROM accounts a JOIN users u ON a.user_id = u.user_ID WHERE a.account_number = ?');
$stmt->bind_param('s', $number);
$stmt->execute();
$receiver = $stmt->get_result()->fetch_assoc();

if (!$receiver) {
    echo json_encode(['success' => false, 'message' => 'Account not found.']);
    exit;
}
if ((int)$receiver['acc_id'] === (int)$accId) {
    echo json_encode(['success' => false, 'message' => 'You cannot send money to your own account.']);
    exit;
}

// scam shield: has this sender completed a transfer to this account before?
$status = 'completed';
$stmt = $conn->prepare('SELECT COUNT(*) AS total FROM transactions WHERE sender_acc_id = ? AND receiver_acc_id = ? AND status = ?');
$stmt->bind_param('iis', $accId, $receiver['acc_id'], $status);
$stmt->execute();
$count = $stmt->get_result()->fetch_assoc();

echo json_encode([
    'success'    => true,
    'name'       => $receiver['name'],
    'first_time' => ((int)$count['total'] === 0)
]);
