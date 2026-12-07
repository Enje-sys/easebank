<?php
// CSV download (opens in Excel): ?type=transactions or ?type=activity. Only the logged-in user's own data.
require_once __DIR__ . '/session.php';
require_once __DIR__ . '/../db.php';

$a = (int)($_SESSION['acc_id'] ?? 0); $u = (int)($_SESSION['user_id'] ?? 0);
if (!$a || !$u) { http_response_code(403); header('Content-Type: text/plain'); echo 'Please log in.'; exit; }

$type = ($_GET['type'] ?? '') === 'activity' ? 'activity' : 'transactions';
// text that starts with = + - @ could run as a formula in Excel, so it is neutralised
function cell($v) { $v = (string)$v; return ($v !== '' && strpos("=+-@\t\r", $v[0]) !== false) ? "'" . $v : $v; }

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="easebank-' . $type . '-' . date('Ymd') . '.csv"');
header('Cache-Control: no-store');
$out = fopen('php://output', 'w');
fwrite($out, "\xEF\xBB\xBF");

if ($type === 'activity') {
    fputcsv($out, ['Date', 'Action', 'Detail']);
    $s = $conn->prepare('SELECT created_at, action, detail FROM activity_log WHERE user_id = ? ORDER BY id DESC');
    $s->bind_param('i', $u); $s->execute();
    foreach ($s->get_result() as $r) { fputcsv($out, [$r['created_at'], cell($r['action']), cell($r['detail'])]); }
} else {
    fputcsv($out, ['Date', 'Type', 'Name or description', 'Amount (PHP)', 'Status', 'Reference no.']);
    $s = $conn->prepare("SELECT t.id, t.created_at, t.amount, t.status,
        IF(t.sender_acc_id = ?, 'sent', 'received') AS dir, IF(t.receiver_acc_id IS NULL, 'bill', 'transfer') AS kind,
        COALESCE(u.name, t.note, 'Bill payment') AS other
      FROM transactions t
      LEFT JOIN accounts x ON x.acc_id = IF(t.sender_acc_id = ?, t.receiver_acc_id, t.sender_acc_id)
      LEFT JOIN users u ON u.user_ID = x.user_id
      WHERE t.sender_acc_id = ? OR t.receiver_acc_id = ? ORDER BY t.id DESC");
    $s->bind_param('iiii', $a, $a, $a, $a); $s->execute();
    foreach ($s->get_result() as $r) {
        $label = $r['kind'] === 'bill' ? 'Bill payment' : ($r['dir'] === 'sent' ? 'Sent' : 'Received');
        $amt = ($r['dir'] === 'sent' ? '-' : '') . number_format((float)$r['amount'], 2, '.', '');
        fputcsv($out, [$r['created_at'], $label, cell($r['other']), $amt, $r['status'], 'T' . str_pad((string)$r['id'], 6, '0', STR_PAD_LEFT)]);
    }
}
fclose($out);
log_activity($conn, $u, 'export', 'Downloaded ' . $type . ' CSV');
