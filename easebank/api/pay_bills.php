<?php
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
if (!$ids || !preg_match('/^\d{4}$/', $pin)) fail('Check the details and try again.');

$err = check_pin($conn, $accId, $pin);
if ($err) fail($err);

function nextDue($due) {
    $day = (int)(new DateTime($due))->format('j');
    $d = new DateTime($due); $today = new DateTime('today');
    for ($i = 0; $i < 36; $i++) {
        $d->modify('first day of next month');
        $d->setDate((int)$d->format('Y'), (int)$d->format('n'), min($day, (int)$d->format('t')));
        if ($d >= $today) break;
    }
    return $d->format('Y-m-d');
}

try {
    $newBal = 0;
    foreach ($ids as $subId) {
        $s = $conn->prepare('SELECT due_date FROM subscriptions WHERE sub_id = ? AND acc_id = ?');
        $s->bind_param('ii', $subId, $accId); $s->execute();
        $row = $s->get_result()->fetch_assoc();
        if (!$row) fail('Bill not found.');

        $next = nextDue($row['due_date']);
        $ref  = 'EB' . strtoupper(bin2hex(random_bytes(4)));

        $call = $conn->prepare('CALL sp_pay_subscription(?, ?, ?, ?, @new_bal)');
        $call->bind_param('iiss', $accId, $subId, $next, $ref);
        $call->execute();
        $call->close();
        while ($conn->more_results()) { $conn->next_result(); }

        $newBal = (float)$conn->query('SELECT @new_bal AS b')->fetch_assoc()['b'];
    }
    $n = count($ids);
    log_activity($conn, $_SESSION['user_id'] ?? null, 'bills_paid', "Paid $n bill(s) via sp_pay_subscription");
    echo json_encode(['success' => true, 'new_balance' => round($newBal, 2), 'message' => "Paid $n bill(s)."]);
} catch (mysqli_sql_exception $e) {
    fail($e->getMessage());
}