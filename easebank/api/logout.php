<?php
require_once __DIR__ . '/session.php';
header('Content-Type: application/json');
require_once __DIR__ . '/../db.php';

if (isset($_SESSION['user_id'])) { log_activity($conn, $_SESSION['user_id'], 'logout', 'Signed out'); }
end_session();

echo json_encode(['success' => true, 'message' => 'Logged out.']);
