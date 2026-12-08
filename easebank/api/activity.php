php
<?php
require_once __DIR__ . '/session.php';
header('Content-Type: application/json');
require_once __DIR__ . '/../db.php';

$u = (int)($_SESSION['user_id'] ?? 0);
if (!$u) { echo json_encode(['success' => false, 'message' => 'Please log in.']); exit; }

$cfg = file_exists(__DIR__ . '/../config.php') ? require __DIR__ . '/../config.php' : [];
$url = ($cfg['mongo_bridge_url'] ?? 'http://127.0.0.1:3001') . '/logs?user_id=' . $u;
$raw = @file_get_contents($url);
$data = $raw ? json_decode($raw, true) : null;

$rows = [];
if (!empty($data['activity'])) {
    foreach ($data['activity'] as $doc) {
        $ts = $doc['timestamp'] ?? date('Y-m-d H:i:s');
        $rows[] = [
            'action'     => $doc['action'] ?? strtolower($doc['event_type'] ?? 'event'),
            'detail'     => $doc['detail'] ?? '',
            'created_at' => date('Y-m-d H:i:s', strtotime($ts))
        ];
    }
}
echo json_encode(['success' => true, 'activity' => $rows]);