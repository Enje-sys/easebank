<?php
header('Content-Type: application/json');
require_once __DIR__ . '/../db.php';

// maintenance job: only allow it to run from the server itself
if (!in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true)) {
    echo json_encode(['success' => false, 'message' => 'Not allowed.']);
    exit;
}

try {
    // active accounts older than 7 days with no transfer in the last 7 days
    $conn->query("UPDATE accounts a SET a.status = 'dormant'
        WHERE a.status = 'active'
          AND a.created_at < NOW() - INTERVAL 7 DAY
          AND NOT EXISTS (
              SELECT 1 FROM transactions t
              WHERE (t.sender_acc_id = a.acc_id OR t.receiver_acc_id = a.acc_id)
                AND t.created_at >= NOW() - INTERVAL 7 DAY
          )");
    echo json_encode(['success' => true, 'message' => $conn->affected_rows . ' account(s) set to dormant.']);
} catch (Exception $e) {
    error_log($e->getMessage());
    echo json_encode(['success' => false, 'message' => 'Dormant check failed.']);
}
