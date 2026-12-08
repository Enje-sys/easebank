<?php
// The bank side of "Pay with Ease Bank": the user confirms a checkout created by a partner app.
require_once __DIR__ . '/session.php';
date_default_timezone_set('Asia/Manila');
header('Cache-Control: no-store');
header('Content-Type: application/json');
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../demo_data.php';
require_once __DIR__ . '/helpers.php';

function fail($m) { echo json_encode(['success' => false, 'message' => $m]); exit; }

$accId = (int)($_SESSION['acc_id'] ?? 0);
if (!$accId) fail('Please log in.');

$token = $_POST['t'] ?? '';
$pin   = $_POST['pin'] ?? '';
if (!preg_match('/^[a-f0-9]{32}$/', $token) || !preg_match('/^\d{4}$/', $pin)) fail('Check the details and try again.');

$err = check_pin($conn, $accId, $pin);
if ($err) fail($err);

$conn->begin_transaction();
try {
    // the checkout must be mine, still open and less than 15 minutes old
    $stmt = $conn->prepare("SELECT provider, plan_id, plan_name, amount FROM checkout_sessions WHERE token = ? AND acc_id = ? AND status = 'created' AND created_at > NOW() - INTERVAL 15 MINUTE FOR UPDATE");
    $stmt->bind_param('si', $token, $accId);
    $stmt->execute();
    $co = $stmt->get_result()->fetch_assoc();
    if (!$co || !isset(PARTNERS[$co['provider']])) { $conn->rollback(); fail('This payment has expired. Go back to the app and try again.'); }

    $stmt = $conn->prepare('SELECT balance FROM accounts WHERE acc_id = ? FOR UPDATE');
    $stmt->bind_param('i', $accId);
    $stmt->execute();
    $balance = (float)$stmt->get_result()->fetch_assoc()['balance'];
    $amount  = (float)$co['amount'];
    if ($balance < $amount) { $conn->rollback(); fail('Insufficient balance.'); }

    $stmt = $conn->prepare('UPDATE accounts SET balance = balance - ? WHERE acc_id = ?');
    $stmt->bind_param('di', $amount, $accId);
    $stmt->execute();

    // link / update the subscription in Upcoming Payments automatically
    $partner = PARTNERS[$co['provider']];
    $next = add_month(date('Y-m-d'));
    $stmt = $conn->prepare('SELECT sub_id FROM subscriptions WHERE acc_id = ? AND provider = ? FOR UPDATE');
    $stmt->bind_param('is', $accId, $co['provider']);
    $stmt->execute();
    $sub = $stmt->get_result()->fetch_assoc();
    if ($sub) {
        $subId = (int)$sub['sub_id'];
        $stmt = $conn->prepare("UPDATE subscriptions SET price = ?, due_date = ?, status = 'unpaid', plan = ?, frequency = 'monthly' WHERE sub_id = ?");
        $stmt->bind_param('dssi', $amount, $next, $co['plan_name'], $subId);
        $stmt->execute();
    } else {
        $stmt = $conn->prepare("INSERT INTO subscriptions (acc_id, name, price, due_date, status, category, frequency, provider, plan) VALUES (?, ?, ?, ?, 'unpaid', ?, 'monthly', ?, ?)");
        $stmt->bind_param('isdssss', $accId, $partner['name'], $amount, $next, $partner['category'], $co['provider'], $co['plan_name']);
        $stmt->execute();
        $subId = (int)$conn->insert_id;
    }

    // transaction record + what the partner app received
    $ref  = 'EB' . strtoupper(bin2hex(random_bytes(4)));
    $note = mb_substr($partner['name'] . ' · ' . $co['plan_name'], 0, 100);
    $stmt = $conn->prepare("INSERT INTO transactions (sender_acc_id, receiver_acc_id, amount, status, note) VALUES (?, NULL, ?, 'completed', ?)");
    $stmt->bind_param('ids', $accId, $amount, $note);
    $stmt->execute();

    $stmt = $conn->prepare('INSERT INTO biller_payments (acc_id, sub_id, service, amount, reference, next_due) VALUES (?, ?, ?, ?, ?, ?)');
    $stmt->bind_param('iisdss', $accId, $subId, $partner['name'], $amount, $ref, $next);
    $stmt->execute();

    $stmt = $conn->prepare("UPDATE checkout_sessions SET status = 'paid', reference = ? WHERE token = ?");
    $stmt->bind_param('ss', $ref, $token);
    $stmt->execute();

    $conn->commit();
} catch (Exception $e) {
    $conn->rollback();
    error_log($e->getMessage());
    fail('Something went wrong. Please try again.');
}

log_activity($conn, $_SESSION['user_id'] ?? null, 'checkout_paid', $partner['name'] . ' · ' . $co['plan_name'] . ' · ₱' . number_format($amount, 2));
echo json_encode(['success' => true, 'reference' => $ref, 'new_balance' => round($balance - $amount, 2), 'message' => 'Payment successful.']);
