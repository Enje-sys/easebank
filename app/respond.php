<?php
require_once __DIR__ . '/session.php';
header('Cache-Control: no-store');
header('Content-Type: application/json');
require_once __DIR__ . '/../db.php';

function fail($m) { echo json_encode(['success' => false, 'message' => $m]); exit; }

$userId = $_SESSION['user_id'] ?? null;
if (!$userId) fail('Please log in.');

$txId   = (int)($_POST['transaction_id'] ?? 0);
$action = $_POST['action'] ?? '';
if ($txId <= 0 || !in_array($action, ['accept', 'decline'], true)) fail('Check the details and try again.');

ensure_undo_schema($conn);   // before the transaction starts (changing a table would end it)
$conn->begin_transaction();
try {
    // lock the transfer row so it can only be answered once
    $stmt = $conn->prepare('SELECT sender_acc_id, receiver_acc_id, amount, status FROM transactions WHERE id = ? FOR UPDATE');
    $stmt->bind_param('i', $txId);
    $stmt->execute();
    $tx = $stmt->get_result()->fetch_assoc();

    $owner = null;
    if ($tx) {
        $stmt = $conn->prepare('SELECT user_id FROM accounts WHERE acc_id = ?');
        $stmt->bind_param('i', $tx['receiver_acc_id']);
        $stmt->execute();
        $owner = $stmt->get_result()->fetch_assoc();
    }
    if (!$tx || $tx['status'] !== 'pending' || !$owner || (int)$owner['user_id'] !== (int)$userId) {
        $conn->rollback();
        fail('Transfer not found.');
    }

    if ($action === 'decline') {
        $stmt = $conn->prepare("UPDATE transactions SET status = 'declined' WHERE id = ?");
        $stmt->bind_param('i', $txId);
        $stmt->execute();
        $conn->commit();
        log_activity($conn, $userId, 'transfer_declined', 'Declined transfer #' . $txId);
        echo json_encode(['success' => true, 'message' => 'Transfer declined.']);
        exit;
    }

    // accept: lock both accounts in a fixed order, then move the money
    $s = (int)$tx['sender_acc_id']; $r = (int)$tx['receiver_acc_id'];
    $ids = [$s, $r]; sort($ids);
    $stmt = $conn->prepare('SELECT acc_id, balance, status FROM accounts WHERE acc_id IN (?, ?) ORDER BY acc_id FOR UPDATE');
    $stmt->bind_param('ii', $ids[0], $ids[1]);
    $stmt->execute();
    $bal = []; $st = [];
    foreach ($stmt->get_result() as $row) { $bal[(int)$row['acc_id']] = (float)$row['balance']; $st[(int)$row['acc_id']] = $row['status']; }
    if (($st[$s] ?? '') === 'frozen' || ($st[$r] ?? '') === 'frozen') { $conn->rollback(); fail('This transfer cannot be completed while an account is frozen.'); }

    $amount = (float)$tx['amount'];
    if (($bal[$s] ?? 0) < $amount) {
        $conn->rollback();
        fail('The sender no longer has enough balance.');
    }

    $stmt = $conn->prepare('UPDATE accounts SET balance = balance - ? WHERE acc_id = ?');
    $stmt->bind_param('di', $amount, $s);
    $stmt->execute();
    $stmt = $conn->prepare('UPDATE accounts SET balance = balance + ? WHERE acc_id = ?');
    $stmt->bind_param('di', $amount, $r);
    $stmt->execute();
    try { $stmt = $conn->prepare("UPDATE transactions SET status = 'completed', completed_at = NOW() WHERE id = ?"); }
    catch (Throwable $e) { $stmt = $conn->prepare("UPDATE transactions SET status = 'completed' WHERE id = ?"); }
    $stmt->bind_param('i', $txId);
    $stmt->execute();

    $conn->commit();
    log_activity($conn, $userId, 'transfer_accepted', 'Accepted ₱' . number_format($amount, 2));
    echo json_encode(['success' => true, 'message' => 'Transfer accepted.']);
} catch (Exception $e) {
    $conn->rollback();
    error_log($e->getMessage());
    fail('Something went wrong. Please try again.');
}
