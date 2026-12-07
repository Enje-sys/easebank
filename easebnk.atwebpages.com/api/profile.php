<?php
// Settings: read / update the profile, change password, change PIN, freeze / unfreeze the account.
require_once __DIR__ . '/session.php';
header('Content-Type: application/json');
require_once __DIR__ . '/../db.php';

function fail($m) { echo json_encode(['success' => false, 'message' => $m]); exit; }
function ok($m, $extra = []) { echo json_encode(array_merge(['success' => true, 'message' => $m], $extra)); exit; }

$userId = (int)($_SESSION['user_id'] ?? 0);
$accId  = (int)($_SESSION['acc_id'] ?? 0);
if (!$userId || !$accId) fail('Please log in.');

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'GET') {
    $s = $conn->prepare('SELECT u.name, u.username, u.email, u.contact_NO, a.account_number, a.status, a.created_at
                         FROM users u INNER JOIN accounts a ON a.user_id = u.user_ID WHERE u.user_ID = ? AND a.acc_id = ?');
    $s->bind_param('ii', $userId, $accId); $s->execute();
    $p = $s->get_result()->fetch_assoc();
    if (!$p) fail('Account not found.');
    $guest = (bool)preg_match('/^(google|apple)-/', $p['username']);
    ok('OK', ['profile' => ['name' => $p['name'], 'username' => $p['username'], 'email' => $guest ? '' : $p['email'],
                            'contact' => $p['contact_NO'], 'status' => $p['status'], 'since' => $p['created_at'], 'guest' => $guest]]);
}

$action = $_POST['action'] ?? '';

if ($action === 'update_profile') {
    $name = trim($_POST['name'] ?? ''); $email = trim($_POST['email'] ?? ''); $contact = trim($_POST['contact_NO'] ?? '');
    if ($name === '' || mb_strlen($name) > 100)                 fail('Enter your name (up to 100 characters).');
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 100) fail('Enter a valid email address.');
    if (!preg_match('/^[0-9+\- ]{7,15}$/', $contact))           fail('Enter a valid contact number.');
    $s = $conn->prepare('SELECT user_ID FROM users WHERE email = ? AND user_ID <> ?');
    $s->bind_param('si', $email, $userId); $s->execute();
    if ($s->get_result()->fetch_assoc()) fail('That email is already used by another account.');
    $s = $conn->prepare('UPDATE users SET name = ?, email = ?, contact_NO = ? WHERE user_ID = ?');
    $s->bind_param('sssi', $name, $email, $contact, $userId); $s->execute();
    log_activity($conn, $userId, 'profile_updated', 'Name, email or contact changed');
    ok('Profile saved.');
}

if ($action === 'change_password') {
    $cur = $_POST['current_password'] ?? ''; $new = $_POST['new_password'] ?? ''; $conf = $_POST['confirm_password'] ?? '';
    if (strlen($new) < 8)   fail('The new password must be at least 8 characters.');
    if ($new !== $conf)     fail('The new passwords do not match.');
    $s = $conn->prepare('SELECT password FROM users WHERE user_ID = ?');
    $s->bind_param('i', $userId); $s->execute();
    $row = $s->get_result()->fetch_assoc();
    if (!$row || !password_verify($cur, $row['password'])) fail('Your current password is not correct.');
    if (password_verify($new, $row['password']))           fail('Choose a password different from the current one.');
    $hash = password_hash($new, PASSWORD_BCRYPT);
    $s = $conn->prepare('UPDATE users SET password = ? WHERE user_ID = ?');
    $s->bind_param('si', $hash, $userId); $s->execute();
    session_regenerate_id(true);
    log_activity($conn, $userId, 'password_changed', null);
    ok('Password changed.');
}

if ($action === 'change_pin') {
    $cur = $_POST['current_pin'] ?? ''; $new = $_POST['new_pin'] ?? ''; $conf = $_POST['confirm_pin'] ?? '';
    if (!preg_match('/^\d{4}$/', $new)) fail('The new PIN must be exactly 4 digits.');
    if ($new !== $conf)                 fail('The new PINs do not match.');
    $err = verify_pin_attempt($conn, $accId, $cur);
    if ($err) fail($err);
    $hash = password_hash($new, PASSWORD_BCRYPT);
    $s = $conn->prepare('UPDATE accounts SET pin_hash = ?, pin_attempts = 0 WHERE acc_id = ?');
    $s->bind_param('si', $hash, $accId); $s->execute();
    log_activity($conn, $userId, 'pin_changed', null);
    ok('PIN changed.');
}

if ($action === 'freeze') {
    $s = $conn->prepare("UPDATE accounts SET status = 'frozen' WHERE acc_id = ? AND status = 'active'");
    $s->bind_param('i', $accId); $s->execute();
    if ($s->affected_rows === 0) fail('Your account cannot be frozen right now.');
    log_activity($conn, $userId, 'account_frozen', 'Payments blocked');
    ok('Account frozen. Nothing can be sent or paid until you unfreeze it.');
}

if ($action === 'unfreeze') {
    $pin = $_POST['pin'] ?? '';
    if (!preg_match('/^\d{4}$/', $pin)) fail('Enter your 4-digit PIN.');
    $err = verify_pin_attempt($conn, $accId, $pin);
    if ($err) fail($err);
    $s = $conn->prepare("UPDATE accounts SET status = 'active' WHERE acc_id = ? AND status = 'frozen'");
    $s->bind_param('i', $accId); $s->execute();
    if ($s->affected_rows === 0) fail('Your account is not frozen.');
    log_activity($conn, $userId, 'account_unfrozen', null);
    ok('Account unfrozen.');
}

fail('Check the details and try again.');
