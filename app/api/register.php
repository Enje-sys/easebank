<?php
header('Content-Type: application/json');
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/helpers.php';

function fail($m) { echo json_encode(['success' => false, 'message' => $m]); exit; }

$name = trim($_POST['name'] ?? ''); $username = trim($_POST['username'] ?? '');
$contact_NO = trim($_POST['contact_NO'] ?? ''); $email = trim($_POST['email'] ?? '');
$password = $_POST['password'] ?? ''; $pin = $_POST['pin'] ?? '';
if ($name === '' || $username === '' || $email === '' || strlen($password) < 8 || !preg_match('/^\d{4}$/', $pin)) fail('Check all fields.');
if ($password !== ($_POST['confirm_password'] ?? '') || $pin !== ($_POST['confirm_pin'] ?? '')) fail('Passwords or PINs do not match.');
if (($_POST['agree_terms'] ?? '') !== '1') fail('Please agree to the Terms and Conditions.');

$hash = password_hash($password, PASSWORD_BCRYPT);
$pinHash = password_hash($pin, PASSWORD_BCRYPT);
$accNum = new_account_number($conn);

try {
    $call = $conn->prepare('CALL sp_register_user(?, ?, ?, ?, ?, ?, ?, @uid, @aid)');
    $call->bind_param('sssssss', $name, $username, $email, $contact_NO, $hash, $pinHash, $accNum);
    $call->execute();
    $call->close();
    while ($conn->more_results()) { $conn->next_result(); }

    $uid = (int)$conn->query('SELECT @uid AS uid')->fetch_assoc()['uid'];
    log_activity($conn, $uid, 'register', 'Account created via sp_register_user');
    echo json_encode(['success' => true, 'message' => 'Account created.']);
} catch (mysqli_sql_exception $e) {
    fail($e->getMessage());
}