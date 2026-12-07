<?php
// The logged-in user's own activity log (sign-ins, payments, security changes).
require_once __DIR__ . '/session.php';
header('Content-Type: application/json');
require_once __DIR__ . '/../db.php';

$u = (int)($_SESSION['user_id'] ?? 0);
if (!$u) { echo json_encode(['success' => false, 'message' => 'Please log in.']); exit; }

$s = $conn->prepare('SELECT action, detail, created_at FROM activity_log WHERE user_id = ? ORDER BY id DESC LIMIT 100');
$s->bind_param('i', $u); $s->execute();
$rows = []; foreach ($s->get_result() as $r) { $rows[] = $r; }
echo json_encode(['success' => true, 'activity' => $rows]);
