<?php
// Lets an account without a PIN (e.g. created with the demo Google/Apple sign-in) create one.
require_once __DIR__ . '/session.php';
header('Cache-Control: no-store');
header('Content-Type: application/json');
require_once __DIR__ . '/../db.php';

function fail($m) { echo json_encode(['success' => false, 'message' => $m]); exit; }

$accId = (int)($_SESSION['acc_id'] ?? 0);
if (!$accId) fail('Please log in.');

$pin = $_POST['pin'] ?? '';
if (!preg_match('/^\d{4}$/', $pin)) fail('PIN must be exactly 4 digits.');
if ($pin !== ($_POST['confirm_pin'] ?? '')) fail('PINs do not match.');

$hash = password_hash($pin, PASSWORD_BCRYPT);
$stmt = $conn->prepare("UPDATE accounts SET pin_hash = ?, pin_attempts = 0 WHERE acc_id = ? AND (pin_hash IS NULL OR pin_hash = '')");
$stmt->bind_param('si', $hash, $accId);
$stmt->execute();
if ($stmt->affected_rows === 0) fail('Your PIN is already set.');

log_activity($conn, $_SESSION['user_id'] ?? null, 'pin_created', null);
echo json_encode(['success' => true, 'message' => 'PIN created.']);
