<?php
require_once __DIR__ . '/session.php';
header('Cache-Control: no-store');
header('Content-Type: application/json');
require_once __DIR__ . '/../db.php';

$accId = $_SESSION['acc_id'] ?? null;
if (!$accId) { echo json_encode(['success' => false, 'message' => 'Please log in.']); exit; }

if (empty($_SESSION['undo_schema'])) { $_SESSION['undo_schema'] = 1; ensure_undo_schema($conn); }   // once per login

$base = 'SELECT t.id, t.amount, t.status, t.created_at,
               IF(t.sender_acc_id = ?, "sent", "received") AS direction,
               IF(t.receiver_acc_id IS NULL, "bill", "transfer") AS kind,
               COALESCE(u.name, t.note, "Bill payment") AS other_name%s
        FROM transactions t
        LEFT JOIN accounts a ON a.acc_id = IF(t.sender_acc_id = ?, t.receiver_acc_id, t.sender_acc_id)
        LEFT JOIN users u ON u.user_ID = a.user_id
        WHERE t.sender_acc_id = ? OR t.receiver_acc_id = ?
        ORDER BY t.id DESC
        LIMIT 50';
$undo = ", CASE WHEN t.status = 'completed' AND t.receiver_acc_id IS NOT NULL AND t.completed_at IS NOT NULL
             THEN GREATEST(0, " . UNDO_WINDOW_SECONDS . " - TIMESTAMPDIFF(SECOND, t.completed_at, NOW())) ELSE 0 END AS undo_secs";
try { $stmt = $conn->prepare(sprintf($base, $undo)); }
catch (Throwable $e) { $stmt = $conn->prepare(sprintf($base, ', 0 AS undo_secs')); }   // database not upgraded yet: still show the history
$stmt->bind_param('iiii', $accId, $accId, $accId, $accId);
$stmt->execute();
$rows = [];
foreach ($stmt->get_result() as $r) $rows[] = $r;

echo json_encode(['success' => true, 'transactions' => $rows]);
