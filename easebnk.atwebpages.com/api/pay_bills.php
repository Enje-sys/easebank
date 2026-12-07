<?php
// Pay one or more bills in a single all-or-nothing step, confirmed with the PIN.
require_once __DIR__ . '/session.php';
date_default_timezone_set('Asia/Manila');
header('Cache-Control: no-store');
header('Content-Type: application/json');
require_once __DIR__ . '/../db.php';

function fail($m) { echo json_encode(['success' => false, 'message' => $m]); exit; }

$accId = (int)($_SESSION['acc_id'] ?? 0);
if (!$accId) fail('Please log in.');

$ids = array_values(array_unique(array_filter(array_map('intval', explode(',', (string)($_POST['ids'] ?? ''))))));
$pin = $_POST['pin'] ?? '';
if (!$ids || count($ids) > 20 || !preg_match('/^\d{4}$/', $pin)) fail('Check the details and try again.');

// account status + PIN (3 wrong tries lock it for 15 minutes)
$err = check_pin($conn, $accId, $pin);
if ($err) fail($err);

// next due date for a monthly bill: same day next month (clamped), and never in the past
function nextDue($due) {
    $day = (int)(new DateTime($due))->format('j');
    $d = new DateTime($due);
    $today = new DateTime('today');
    for ($i = 0; $i < 36; $i++) {
        $d->modify('first day of next month');
        $d->setDate((int)$d->format('Y'), (int)$d->format('n'), min($day, (int)$d->format('t')));
        if ($d >= $today) break;
    }
    return $d->format('Y-m-d');
}

$conn->begin_transaction();
try {
    $stmt = $conn->prepare('SELECT balance FROM accounts WHERE acc_id = ? FOR UPDATE');
    $stmt->bind_param('i', $accId);
    $stmt->execute();
    $balance = (float)$stmt->get_result()->fetch_assoc()['balance'];

    // lock the bills; they must all be mine and still unpaid (stops double payment)
    $marks = implode(',', array_fill(0, count($ids), '?'));
    $stmt = $conn->prepare("SELECT sub_id, name, price, due_date, frequency FROM subscriptions WHERE acc_id = ? AND status = 'unpaid' AND sub_id IN ($marks) FOR UPDATE");
    $stmt->bind_param('i' . str_repeat('i', count($ids)), $accId, ...$ids);
    $stmt->execute();
    $bills = [];
    foreach ($stmt->get_result() as $r) $bills[] = $r;

    if (count($bills) !== count($ids)) { $conn->rollback(); fail('One of these bills is no longer available. Refresh and try again.'); }

    $total = 0.0;
    foreach ($bills as $b) $total += (float)$b['price'];
    $total = round($total, 2);
    if ($balance < $total) { $conn->rollback(); fail('Insufficient balance.'); }

    $stmt = $conn->prepare('UPDATE accounts SET balance = balance - ? WHERE acc_id = ?');
    $stmt->bind_param('di', $total, $accId);
    $stmt->execute();

    foreach ($bills as $b) {
        $amount = (float)$b['price'];
        $note = mb_substr($b['name'], 0, 100);
        $stmt = $conn->prepare("INSERT INTO transactions (sender_acc_id, receiver_acc_id, amount, status, note) VALUES (?, NULL, ?, 'completed', ?)");
        $stmt->bind_param('ids', $accId, $amount, $note);
        $stmt->execute();

        $next = null;
        if ($b['frequency'] === 'monthly') {
            $next = nextDue($b['due_date']);
            $stmt = $conn->prepare('UPDATE subscriptions SET due_date = ? WHERE sub_id = ?');
            $stmt->bind_param('si', $next, $b['sub_id']);
        } else {
            $stmt = $conn->prepare("UPDATE subscriptions SET status = 'paid' WHERE sub_id = ?");
            $stmt->bind_param('i', $b['sub_id']);
        }
        $stmt->execute();

        // the partner app "receives" the payment (demo biller)
        $ref = 'EB' . strtoupper(bin2hex(random_bytes(4)));
        $stmt = $conn->prepare('INSERT INTO biller_payments (acc_id, sub_id, service, amount, reference, next_due) VALUES (?, ?, ?, ?, ?, ?)');
        $stmt->bind_param('iisdss', $accId, $b['sub_id'], $note, $amount, $ref, $next);
        $stmt->execute();
    }

    $conn->commit();
} catch (Exception $e) {
    $conn->rollback();
    error_log($e->getMessage());
    fail('Something went wrong. Please try again.');
}

$n = count($bills);
log_activity($conn, $_SESSION['user_id'] ?? null, 'bills_paid', 'Paid ₱' . number_format($total, 2) . ' for ' . $n . ($n === 1 ? ' bill' : ' bills'));
echo json_encode(['success' => true, 'new_balance' => round($balance - $total, 2),
    'message' => 'Paid ₱' . number_format($total, 2) . ' for ' . $n . ($n === 1 ? ' bill.' : ' bills.')]);
