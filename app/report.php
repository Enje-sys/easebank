<?php
// Dynamic report for the logged-in user: summary, monthly money in/out, top recipients,
// bill spending by category and the savings balance over time.
require_once __DIR__ . '/session.php';
date_default_timezone_set('Asia/Manila');
header('Content-Type: application/json');
require_once __DIR__ . '/../db.php';

function fail($m) { echo json_encode(['success' => false, 'message' => $m]); exit; }
function rows($conn, $sql, $types, ...$params) {
    $s = $conn->prepare($sql); $s->bind_param($types, ...$params); $s->execute();
    $out = []; foreach ($s->get_result() as $r) { $out[] = $r; } return $out;
}

$a = (int)($_SESSION['acc_id'] ?? 0);
if (!$a) fail('Please log in.');

// 1) totals (one table)
$sum = rows($conn, "SELECT
    COALESCE(SUM(CASE WHEN t.status='completed' AND t.sender_acc_id=? AND t.receiver_acc_id IS NOT NULL THEN t.amount END),0) AS sent,
    COALESCE(SUM(CASE WHEN t.status='completed' AND t.receiver_acc_id=? THEN t.amount END),0) AS received,
    COALESCE(SUM(CASE WHEN t.status='completed' AND t.sender_acc_id=? AND t.receiver_acc_id IS NULL THEN t.amount END),0) AS bills,
    COALESCE(SUM(t.status='completed'),0) AS completed,
    COALESCE(SUM(t.status='pending'),0) AS pending,
    COALESCE(SUM(t.status='declined'),0) AS declined
  FROM transactions t WHERE t.sender_acc_id=? OR t.receiver_acc_id=?", 'iiiii', $a, $a, $a, $a, $a)[0];

// 2) money in / out per month, last 6 months
$start = date('Y-m-01', strtotime('first day of -5 month'));
$byMonth = [];
foreach (rows($conn, "SELECT DATE_FORMAT(t.created_at,'%Y-%m') AS ym,
    COALESCE(SUM(CASE WHEN t.sender_acc_id=? AND t.receiver_acc_id IS NOT NULL THEN t.amount END),0) AS sent,
    COALESCE(SUM(CASE WHEN t.receiver_acc_id=? THEN t.amount END),0) AS received,
    COALESCE(SUM(CASE WHEN t.sender_acc_id=? AND t.receiver_acc_id IS NULL THEN t.amount END),0) AS bills
  FROM transactions t
  WHERE (t.sender_acc_id=? OR t.receiver_acc_id=?) AND t.status='completed' AND t.created_at >= ?
  GROUP BY ym", 'iiiiis', $a, $a, $a, $a, $a, $start) as $r) { $byMonth[$r['ym']] = $r; }
$monthly = [];
for ($i = 5; $i >= 0; $i--) {
    $ym = date('Y-m', strtotime("first day of -$i month"));
    $r = $byMonth[$ym] ?? ['sent' => 0, 'received' => 0, 'bills' => 0];
    $monthly[] = ['label' => date('M Y', strtotime($ym . '-01')), 'sent' => (float)$r['sent'], 'received' => (float)$r['received'], 'bills' => (float)$r['bills']];
}

// 3) top recipients (INNER JOIN across transactions, accounts and users)
$recipients = rows($conn, "SELECT u.name, COUNT(*) AS n, SUM(t.amount) AS total
  FROM transactions t
  INNER JOIN accounts a ON a.acc_id = t.receiver_acc_id
  INNER JOIN users u ON u.user_ID = a.user_id
  WHERE t.sender_acc_id = ? AND t.status = 'completed'
  GROUP BY u.user_ID, u.name ORDER BY total DESC LIMIT 5", 'i', $a);

// 4) bill spending by category (LEFT JOIN keeps payments whose bill was deleted)
$categories = rows($conn, "SELECT COALESCE(s.category, 'Other') AS category, SUM(bp.amount) AS total, COUNT(*) AS n
  FROM biller_payments bp
  LEFT JOIN subscriptions s ON s.sub_id = bp.sub_id
  WHERE bp.acc_id = ?
  GROUP BY COALESCE(s.category, 'Other') ORDER BY total DESC", 'i', $a);

// 5) savings balance over time: start from today's balance and undo each transaction going backwards
$bal = (float)rows($conn, 'SELECT balance FROM accounts WHERE acc_id = ?', 'i', $a)[0]['balance'];
$sum['balance'] = $bal;
$series = [];
foreach (rows($conn, "SELECT t.amount, t.created_at, t.receiver_acc_id FROM transactions t
  WHERE (t.sender_acc_id=? OR t.receiver_acc_id=?) AND t.status='completed' ORDER BY t.id DESC LIMIT 40", 'ii', $a, $a) as $t) {
    $series[] = ['label' => date('M d', strtotime($t['created_at'])), 'balance' => round($bal, 2)];
    $bal += ((int)$t['receiver_acc_id'] === $a ? -1 : 1) * (float)$t['amount'];
}
$series[] = ['label' => 'Start', 'balance' => round($bal, 2)];
$series = array_reverse($series);

foreach (['sent', 'received', 'bills'] as $k) { $sum[$k] = (float)$sum[$k]; }
foreach (['completed', 'pending', 'declined'] as $k) { $sum[$k] = (int)$sum[$k]; }
echo json_encode(['success' => true, 'summary' => $sum, 'monthly' => $monthly, 'recipients' => $recipients, 'categories' => $categories, 'balance_series' => $series]);
