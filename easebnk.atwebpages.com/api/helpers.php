<?php
// Shared helpers for the API.

const UNDO_WINDOW_SECONDS = 300;   // a completed transfer can be undone by the sender for 5 minutes

function client_ip() { return substr($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0', 0, 45); }

function new_account_number($conn) {
    do {
        $n = '';
        for ($i = 0; $i < 10; $i++) { $n .= random_int(0, 9); }
        $c = $conn->prepare('SELECT acc_id FROM accounts WHERE account_number = ?');
        $c->bind_param('s', $n);
        $c->execute();
        $c->store_result();
    } while ($c->num_rows > 0);
    return $n;
}

// Same day next month (clamped to the month's length)
function add_month($date) {
    $d = new DateTime($date);
    $day = (int)$d->format('j');
    $d->modify('first day of next month');
    $d->setDate((int)$d->format('Y'), (int)$d->format('n'), min($day, (int)$d->format('t')));
    return $d->format('Y-m-d');
}

// Makes sure the database can do "undo": the completed_at column and the 'reversed' status.
// Runs by itself, so no SQL has to be pasted. Never call it inside an open database transaction.
function ensure_undo_schema($conn) {
    try {
        $have = [];
        $res = $conn->query("SELECT COLUMN_NAME, COLUMN_TYPE FROM information_schema.COLUMNS
                             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'transactions' AND COLUMN_NAME IN ('completed_at', 'status')");
        foreach ($res as $row) { $have[$row['COLUMN_NAME']] = $row['COLUMN_TYPE']; }
        if (!isset($have['completed_at'])) {
            $conn->query('ALTER TABLE transactions ADD COLUMN completed_at DATETIME NULL DEFAULT NULL');
        }
        if (isset($have['status']) && stripos($have['status'], 'enum') === 0 && stripos($have['status'], 'reversed') === false) {
            $conn->query("ALTER TABLE transactions MODIFY status ENUM('pending','completed','declined','reversed') NOT NULL DEFAULT 'pending'");
        }
        return true;
    } catch (Throwable $e) {
        error_log('ensure_undo_schema: ' . $e->getMessage());
        return false;
    }
}

// One line in the user activity log. A logging problem never breaks the action itself.
function log_activity($conn, $userId, $action, $detail = null) {
    try {
        $ip  = client_ip();
        $uid = $userId === null ? null : (int)$userId;
        $detail = $detail === null ? null : mb_substr((string)$detail, 0, 255);
        $s = $conn->prepare('INSERT INTO activity_log (user_id, action, detail, ip) VALUES (?, ?, ?, ?)');
        $s->bind_param('isss', $uid, $action, $detail, $ip);
        $s->execute();
    } catch (Throwable $e) { error_log('log_activity: ' . $e->getMessage()); }
}

// ---- login throttling: 5 wrong passwords per username or 20 per connection in 10 minutes ----
function login_blocked($conn, $username) {
    try {
        $s = $conn->prepare('SELECT COUNT(*) AS c FROM login_attempts WHERE username = ? AND created_at > NOW() - INTERVAL 10 MINUTE');
        $s->bind_param('s', $username); $s->execute();
        if ((int)$s->get_result()->fetch_assoc()['c'] >= 5) return true;
        $ip = client_ip();
        $s = $conn->prepare('SELECT COUNT(*) AS c FROM login_attempts WHERE ip = ? AND created_at > NOW() - INTERVAL 10 MINUTE');
        $s->bind_param('s', $ip); $s->execute();
        return (int)$s->get_result()->fetch_assoc()['c'] >= 20;
    } catch (Throwable $e) { return false; }
}
function record_failed_login($conn, $username) {
    try {
        $ip = client_ip(); $u = mb_substr($username, 0, 50);
        $s = $conn->prepare('INSERT INTO login_attempts (ip, username) VALUES (?, ?)');
        $s->bind_param('ss', $ip, $u); $s->execute();
        if (random_int(1, 50) === 1) { $conn->query('DELETE FROM login_attempts WHERE created_at < NOW() - INTERVAL 1 DAY'); }
    } catch (Throwable $e) { error_log('record_failed_login: ' . $e->getMessage()); }
}
function clear_failed_logins($conn, $username) {
    try {
        $s = $conn->prepare('DELETE FROM login_attempts WHERE username = ?');
        $s->bind_param('s', $username); $s->execute();
    } catch (Throwable $e) {}
}

// ---- PIN: 3 wrong tries lock it for 15 minutes ----
// Returns an error message, or null when the PIN is right. Does not look at the account status.
function verify_pin_attempt($conn, $accId, $pin) {
    $stmt = $conn->prepare('SELECT pin_hash, pin_attempts FROM accounts WHERE acc_id = ?');
    $stmt->bind_param('i', $accId);
    $stmt->execute();
    $me = $stmt->get_result()->fetch_assoc();
    if (!$me) return 'Account not found.';
    if (empty($me['pin_hash'])) return 'Create your PIN first.';
    $attempts = (int)$me['pin_attempts'];

    if ($attempts >= 3) {
        $locked = true;
        try {
            $s = $conn->prepare("SELECT 1 FROM activity_log l JOIN accounts a ON a.user_id = l.user_id WHERE a.acc_id = ? AND l.action = 'pin_locked' AND l.created_at > NOW() - INTERVAL 15 MINUTE LIMIT 1");
            $s->bind_param('i', $accId); $s->execute();
            $locked = (bool)$s->get_result()->fetch_row();
        } catch (Throwable $e) { $locked = true; }
        if ($locked) return 'Your PIN is locked. Try again in 15 minutes.';
        $s = $conn->prepare('UPDATE accounts SET pin_attempts = 0 WHERE acc_id = ?');
        $s->bind_param('i', $accId); $s->execute();
        $attempts = 0;
    }

    if (!password_verify($pin, $me['pin_hash'])) {
        $s = $conn->prepare('UPDATE accounts SET pin_attempts = pin_attempts + 1 WHERE acc_id = ?');
        $s->bind_param('i', $accId); $s->execute();
        $left = 2 - $attempts;
        log_activity($conn, $_SESSION['user_id'] ?? null, $left > 0 ? 'pin_failed' : 'pin_locked', $left > 0 ? "$left tries left" : 'Locked for 15 minutes');
        return $left > 0 ? "Incorrect PIN. $left tries left." : 'Your PIN is locked. Try again in 15 minutes.';
    }
    if ($attempts > 0) {
        $s = $conn->prepare('UPDATE accounts SET pin_attempts = 0 WHERE acc_id = ?');
        $s->bind_param('i', $accId); $s->execute();
    }
    return null;
}

// Account must be active, then the PIN must be right. Returns an error message or null.
function check_pin($conn, $accId, $pin) {
    $stmt = $conn->prepare('SELECT status FROM accounts WHERE acc_id = ?');
    $stmt->bind_param('i', $accId);
    $stmt->execute();
    $me = $stmt->get_result()->fetch_assoc();
    if (!$me) return 'Account not found.';
    if ($me['status'] === 'frozen')  return 'Your account is frozen. Unfreeze it in Settings first.';
    if ($me['status'] === 'dormant') return 'Your account is dormant. Reactivate it to make payments.';
    return verify_pin_attempt($conn, $accId, $pin);
}
