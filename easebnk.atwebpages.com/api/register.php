<?php
header('Content-Type: application/json');
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/helpers.php';
ini_set('display_errors', '0');

function fail($m) { echo json_encode(['success' => false, 'message' => $m]); exit; }

$name       = trim($_POST['name'] ?? '');
$username   = trim($_POST['username'] ?? '');
$contact_NO = trim($_POST['contact_NO'] ?? '');
$email      = trim($_POST['email'] ?? '');
$password   = $_POST['password'] ?? '';
$pin        = $_POST['pin'] ?? '';
$confirm    = $_POST['confirm_password'] ?? '';
$confirmPin = $_POST['confirm_pin'] ?? '';

if ($name === '' || $username === '' || $contact_NO === '' || $email === '' || $password === '' || $pin === '') fail('Please fill in all fields.');
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) fail('Enter a valid email address.');
if (strlen($password) < 8) fail('Password must be at least 8 characters.');
if ($password !== $confirm) fail('Passwords do not match.');
if (($_POST['agree_terms'] ?? '') !== '1') fail('Please agree to the Terms and Conditions.');
if (!preg_match('/^\d{4}$/', $pin)) fail('PIN must be exactly 4 digits.');
if ($pin !== $confirmPin) fail('PINs do not match.');
if (!preg_match('/^[A-Za-z0-9_]{3,30}$/', $username)) fail('Username: 3 to 30 letters, numbers or underscores.');
if (!preg_match('/^[0-9+\- ]{7,15}$/', $contact_NO)) fail('Enter a valid contact number.');
if (mb_strlen($name) > 100) fail('Name is too long.');

$stmt = $conn->prepare('SELECT user_ID FROM users WHERE username = ? OR email = ?');
$stmt->bind_param('ss', $username, $email);
$stmt->execute();
$stmt->store_result();
if ($stmt->num_rows > 0) fail('Username or email is already taken.');

try {   // at most 5 sign-ups per hour from one connection
    $ip = client_ip();
    $c = $conn->prepare("SELECT COUNT(*) AS c FROM activity_log WHERE action = 'register' AND ip = ? AND created_at > NOW() - INTERVAL 1 HOUR");
    $c->bind_param('s', $ip); $c->execute();
    if ((int)$c->get_result()->fetch_assoc()['c'] >= 5) fail('Too many sign-ups from this connection. Please try again later.');
} catch (Throwable $e) {}

$initial_balance = 20500.00; // starting balance for the school demo

$conn->begin_transaction();
try {
    $hash = password_hash($password, PASSWORD_BCRYPT);
    $stmt = $conn->prepare('INSERT INTO users (name, username, password, contact_NO, email) VALUES (?, ?, ?, ?, ?)');
    $stmt->bind_param('sssss', $name, $username, $hash, $contact_NO, $email);
    $stmt->execute();
    $userId = $conn->insert_id;

    do {
        $number = '';
        for ($i = 0; $i < 10; $i++) { $number .= random_int(0, 9); }
        $check = $conn->prepare('SELECT acc_id FROM accounts WHERE account_number = ?');
        $check->bind_param('s', $number);
        $check->execute();
        $check->store_result();
    } while ($check->num_rows > 0);

    $pinHash = password_hash($pin, PASSWORD_BCRYPT);
    $stmt = $conn->prepare('INSERT INTO accounts (user_id, account_number, balance, pin_hash, pin_attempts) VALUES (?, ?, ?, ?, 0)');
    $stmt->bind_param('isds', $userId, $number, $initial_balance, $pinHash);
    $stmt->execute();

    $conn->commit();
    log_activity($conn, $userId, 'register', 'Account created');
} catch (Exception $e) {
    $conn->rollback();
    error_log($e->getMessage());
    fail('Something went wrong. Please try again.');
}

echo json_encode(['success' => true, 'message' => 'Account created.']);
