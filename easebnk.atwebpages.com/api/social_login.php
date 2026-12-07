<?php
// DEMO "Sign in with Google / Apple". It never logs anyone into a shared account:
// each browser gets its OWN private guest account, and a secret kept in that browser's cookie
// is what lets the same browser come back to it. No real Google or Apple login is involved.
require_once __DIR__ . '/session.php';
header('Content-Type: application/json');
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../demo_data.php';

function fail($m) { echo json_encode(['success' => false, 'message' => $m]); exit; }

$provider = $_POST['provider'] ?? '';
$choice   = $_POST['account'] ?? '';
if (!isset(SOCIAL[$provider]['accounts'][$choice])) fail('Choose one of the sample accounts.');
[$name] = SOCIAL[$provider]['accounts'][$choice];
$cookieName = 'eb_guest_' . $provider . '_' . $choice;
$userId = null;

// same browser coming back: the cookie secret must match
$ck = (string)($_COOKIE[$cookieName] ?? '');
if (preg_match('/^([a-z]+-[a-z]+-[a-f0-9]{8}):([a-f0-9]{32})$/', $ck, $m)) {
    $stmt = $conn->prepare('SELECT user_ID, password FROM users WHERE username = ?');
    $stmt->bind_param('s', $m[1]); $stmt->execute();
    $u = $stmt->get_result()->fetch_assoc();
    if ($u && password_verify($m[2], $u['password'])) { $userId = (int)$u['user_ID']; }
}

// otherwise make a brand-new private guest account
if (!$userId) {
    try {
        $ip = client_ip();
        $s = $conn->prepare("SELECT COUNT(*) AS c FROM activity_log WHERE action = 'guest_created' AND ip = ? AND created_at > NOW() - INTERVAL 1 HOUR");
        $s->bind_param('s', $ip); $s->execute();
        if ((int)$s->get_result()->fetch_assoc()['c'] >= 10) fail('Too many sign-ins from this connection. Please try again later.');
    } catch (Throwable $e) {}

    $username = $provider . '-' . $choice . '-' . bin2hex(random_bytes(4));
    $token    = bin2hex(random_bytes(16));
    $hash     = password_hash($token, PASSWORD_BCRYPT);
    $email    = $username . '@guest.invalid';
    $contact  = '';
    try {
        $conn->begin_transaction();
        $stmt = $conn->prepare('INSERT INTO users (name, username, password, contact_NO, email) VALUES (?, ?, ?, ?, ?)');
        $stmt->bind_param('sssss', $name, $username, $hash, $contact, $email);
        $stmt->execute();
        $userId  = (int)$conn->insert_id;
        $number  = new_account_number($conn);
        $balance = 20500.00;
        $stmt = $conn->prepare('INSERT INTO accounts (user_id, account_number, balance, pin_attempts) VALUES (?, ?, ?, 0)');
        $stmt->bind_param('isd', $userId, $number, $balance);
        $stmt->execute();
        $conn->commit();
    } catch (Throwable $e) {
        $conn->rollback();
        error_log($e->getMessage());
        fail('Something went wrong. Please try again.');
    }
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    setcookie($cookieName, $username . ':' . $token, ['expires' => time() + 31536000, 'path' => '/', 'secure' => $https, 'httponly' => true, 'samesite' => 'Lax']);
    log_activity($conn, $userId, 'guest_created', SOCIAL[$provider]['label'] . ' demo account');
}

$stmt = $conn->prepare('SELECT acc_id FROM accounts WHERE user_id = ?');
$stmt->bind_param('i', $userId); $stmt->execute();
$acc = $stmt->get_result()->fetch_assoc();
if (!$acc) fail('Something went wrong. Please try again.');

start_login_session($userId, $acc['acc_id']);
log_activity($conn, $userId, 'login', 'Signed in with ' . SOCIAL[$provider]['label'] . ' (demo)');

echo json_encode(['success' => true, 'message' => 'Login successful.']);
