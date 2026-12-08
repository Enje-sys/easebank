<?php
require_once __DIR__ . '/session.php';
header('Cache-Control: no-store');
header('Content-Type: application/json');
require_once __DIR__ . '/../db.php';

function fail($m) { echo json_encode(['success' => false, 'message' => $m]); exit; }

$userId = (int)($_SESSION['user_id'] ?? 0);
$senderAcc = (int)($_SESSION['acc_id'] ?? 0);
if (!$userId || !$senderAcc) fail('Please log in.');

$number = trim($_POST['account_number'] ?? '');
$pin    = $_POST['pin'] ?? '';
$amount = round((float)($_POST['amount'] ?? 0), 2);
if (!preg_match('/^\d{10}$/', $number) || !preg_match('/^\d{4}$/', $pin)) fail('Check the details and try again.');

$err = check_pin($conn, $senderAcc, $pin);
if ($err) fail($err);

$stmt = $conn->prepare('SELECT acc_id FROM accounts WHERE account_number = ?');
$stmt->bind_param('s', $number); $stmt->execute();
$rec = $stmt->get_result()->fetch_assoc();
if (!$rec) fail('Account not found.');
$receiverAcc = (int)$rec['acc_id'];

try {
    // Calls Stored Procedure sp_transfer_funds -> fires BEFORE trigger trg_transactions_bi
    $call = $conn->prepare('CALL sp_transfer_funds(?, ?, ?, @tid)');
    $call->bind_param('iid', $senderAcc, $receiverAcc, $amount);
    $call->execute();
    $call->close();
    while ($conn->more_results()) { $conn->next_result(); }

    $tid = (int)$conn->query('SELECT @tid AS tid')->fetch_assoc()['tid'];
    log_activity($conn, $userId, 'transfer_sent', 'Sent ₱' . number_format($amount, 2) . ' to ****' . substr($number, -4) . " (Txn #$tid)", ['amount' => $amount]);
    echo json_encode(['success' => true, 'message' => 'Transfer sent. Waiting for the receiver to accept.']);
} catch (mysqli_sql_exception $e) {
    // Shows exact MySQL SIGNAL trigger/procedure error in the EaseBank UI!
    fail($e->getMessage());
}