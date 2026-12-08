<?php
// Undo a transfer you sent:
//  - still pending  -> it is cancelled (no money has moved)
//  - completed      -> reversed, but only within 5 minutes of the receiver accepting it,
//                      and only if the receiver still has the money
require_once __DIR__ . '/session.php';
header('Content-Type: application/json');
require_once __DIR__ . '/../db.php';

function fail($m) { echo json_encode(['success' => false, 'message' => $m]); exit; }
function ok($m) { echo json_encode(['success' => true, 'message' => $m]); exit; }

$userId = (int)($_SESSION['user_id'] ?? 0);
$me     = (int)($_SESSION['acc_id'] ?? 0);
if (!$userId || !$me) fail('Please log in.');
$id = (int)($_POST['transaction_id'] ?? 0);
if ($id <= 0) fail('Transfer not found.');

if (!ensure_undo_schema($conn)) fail('Undo is not available yet. The database needs a one-time update.');

$receiverUser = null; $cancelled = false; $amount = 0.0;
$conn->begin_transaction();
try {
    // lock the transfer so it can only be changed once
    $s = $conn->prepare('SELECT sender_acc_id, receiver_acc_id, amount, status, completed_at,
                                TIMESTAMPDIFF(SECOND, completed_at, NOW()) AS age FROM transactions WHERE id = ? FOR UPDATE');
    $s->bind_param('i', $id); $s->execute();
    $t = $s->get_result()->fetch_assoc();
    if (!$t || (int)$t['sender_acc_id'] !== $me || $t['receiver_acc_id'] === null) { $conn->rollback(); fail('Transfer not found.'); }
    $amount = (float)$t['amount']; $r = (int)$t['receiver_acc_id'];

    if ($t['status'] === 'pending') {
        $s = $conn->prepare("UPDATE transactions SET status = 'reversed' WHERE id = ?");
        $s->bind_param('i', $id); $s->execute();
        $cancelled = true;
    } else {
        if ($t['status'] !== 'completed')   { $conn->rollback(); fail('This transfer cannot be undone.'); }
        if ($t['completed_at'] === null)    { $conn->rollback(); fail('This transfer can no longer be undone.'); }
        if ((int)$t['age'] > UNDO_WINDOW_SECONDS) { $conn->rollback(); fail('The undo window has closed.'); }

        $ids = [$me, $r]; sort($ids);
        $s = $conn->prepare('SELECT acc_id, balance, status, user_id FROM accounts WHERE acc_id IN (?, ?) ORDER BY acc_id FOR UPDATE');
        $s->bind_param('ii', $ids[0], $ids[1]); $s->execute();
        $bal = []; $st = []; $usr = [];
        foreach ($s->get_result() as $row) { $bal[(int)$row['acc_id']] = (float)$row['balance']; $st[(int)$row['acc_id']] = $row['status']; $usr[(int)$row['acc_id']] = (int)$row['user_id']; }
        if (($st[$me] ?? '') === 'frozen' || ($st[$r] ?? '') === 'frozen') { $conn->rollback(); fail('Undo is not possible while an account is frozen.'); }
        if (($bal[$r] ?? 0) < $amount) { $conn->rollback(); fail('The receiver has already used this money, so it cannot be undone.'); }

        $s = $conn->prepare('UPDATE accounts SET balance = balance - ? WHERE acc_id = ?');
        $s->bind_param('di', $amount, $r); $s->execute();
        $s = $conn->prepare('UPDATE accounts SET balance = balance + ? WHERE acc_id = ?');
        $s->bind_param('di', $amount, $me); $s->execute();
        $s = $conn->prepare("UPDATE transactions SET status = 'reversed' WHERE id = ?");
        $s->bind_param('i', $id); $s->execute();
        $receiverUser = $usr[$r] ?? null;
    }
    $conn->commit();
} catch (Throwable $e) {
    $conn->rollback();
    error_log('undo: ' . $e->getMessage());
    fail('Something went wrong. Please try again.');
}

if ($cancelled) {
    log_activity($conn, $userId, 'transfer_cancelled', 'Cancelled transfer #' . $id . ' before it was accepted');
    ok('Transfer cancelled. No money moved.');
}
log_activity($conn, $userId, 'transfer_undone', 'Undid transfer #' . $id . ' (₱' . number_format($amount, 2) . ' returned to you)');
if ($receiverUser) { log_activity($conn, $receiverUser, 'transfer_reversed', 'A transfer of ₱' . number_format($amount, 2) . ' was reversed by the sender'); }
ok('Transfer undone. ₱' . number_format($amount, 2) . ' is back in your account.');
