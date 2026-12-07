<?php
require_once __DIR__ . '/session.php';
header('Cache-Control: no-store');
header('Content-Type: application/json');
require_once __DIR__ . '/../db.php';

$accId = $_SESSION['acc_id'] ?? null;
if (!$accId) { echo json_encode(['success' => false, 'message' => 'Please log in.']); exit; }

$stmt = $conn->prepare("SELECT t.id, t.amount, t.created_at, u.name AS sender_name
    FROM transactions t
    JOIN accounts a ON a.acc_id = t.sender_acc_id
    JOIN users u ON u.user_ID = a.user_id
    WHERE t.receiver_acc_id = ? AND t.status = 'pending'
    ORDER BY t.id DESC");
$stmt->bind_param('i', $accId);
$stmt->execute();
$rows = [];
foreach ($stmt->get_result() as $r) $rows[] = $r;

echo json_encode(['success' => true, 'pending' => $rows]);
