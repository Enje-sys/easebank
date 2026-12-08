<?php
require_once __DIR__ . '/session.php';
header('Content-Type: application/json');
require_once __DIR__ . '/../db.php';

function fail($m) { echo json_encode(['success' => false, 'message' => $m]); exit; }

$username = trim($_POST['username'] ?? '');
$password = $_POST['password'] ?? '';
if ($username === '' || $password === '') fail('Please fill in all fields.');
if (login_blocked($conn, $username)) fail('Too many attempts. Please wait 10 minutes and try again.');

$stmt = $conn->prepare('SELECT user_ID, password FROM users WHERE username = ?');
$stmt->bind_param('s', $username);
$stmt->execute();
$user = $stmt->get_result()->fetch_assoc();

if (!$user) {
    password_hash($password, PASSWORD_BCRYPT);   // same work whether or not the username exists
    record_failed_login($conn, $username);
    fail('Invalid username or password.');
}
if (!password_verify($password, $user['password'])) {
    record_failed_login($conn, $username);
    log_activity($conn, $user['user_ID'], 'login_failed', 'Wrong password');
    fail('Invalid username or password.');
}

$stmt = $conn->prepare('SELECT acc_id FROM accounts WHERE user_id = ?');
$stmt->bind_param('i', $user['user_ID']);
$stmt->execute();
$account = $stmt->get_result()->fetch_assoc();
if (!$account) { error_log('login: no account for user ' . $user['user_ID']); fail('Something went wrong. Please try again.'); }

clear_failed_logins($conn, $username);
start_login_session($user['user_ID'], $account['acc_id']);
log_activity($conn, $user['user_ID'], 'login', 'Signed in');

echo json_encode(['success' => true, 'message' => 'Login successful.']);
