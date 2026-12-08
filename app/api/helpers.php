<?php
const UNDO_WINDOW_SECONDS = 300;
function client_ip() { return substr($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0', 0, 45); }

function new_account_number($conn) {
    do {
        $n = '';
        for ($i = 0; $i < 10; $i++) { $n .= random_int(0, 9); }
        $c = $conn->prepare('SELECT acc_id FROM accounts WHERE account_number = ?');
        $c->bind_param('s', $n); $c->execute(); $c->store_result();
    } while ($c->num_rows > 0);
    return $n;
}

function add_month($date) {
    $d = new DateTime($date);
    $day = (int)$d->format('j');
    $d->modify('first day of next month');
    $d->setDate((int)$d->format('Y'), (int)$d->format('n'), min($day, (int)$d->format('t')));
    return $d->format('Y-m-d');
}

function ensure_undo_schema($conn) { return true; }

// Writes to BOTH MySQL activity_log AND MongoDB Atlas (easebank.activity_logs)
function log_activity($conn, $userId, $action, $detail = null, $extra = []) {
    try {
        $ip  = client_ip();
        $uid = $userId === null ? null : (int)$userId;
        $detailStr = $detail === null ? null : mb_substr((string)$detail, 0, 255);
        $s = $conn->prepare('INSERT INTO activity_log (user_id, action, detail, ip) VALUES (?, ?, ?, ?)');
        $s->bind_param('isss', $uid, $action, $detailStr, $ip);
        $s->execute();
    } catch (Throwable $e) { error_log('MySQL log_activity: ' . $e->getMessage()); }

    try {
        $cfg = file_exists(__DIR__ . '/../config.php') ? require __DIR__ . '/../config.php' : [];
        $url = ($cfg['mongo_bridge_url'] ?? 'http://127.0.0.1:3001') . '/log';
        $payload = array_merge([
            'user_id'    => $userId === null ? null : (int)$userId,
            'event_type' => strtoupper($action),
            'action'     => $action,
            'detail'     => $detail,
            'device'     => ['type' => 'web', 'ip' => client_ip()],
        ], $extra);
        $ctx = stream_context_create(['http' => [
            'method' => 'POST', 'header' => "Content-Type: application/json\r\n",
            'content' => json_encode($payload), 'timeout' => 2
        ]]);
        @file_get_contents($url, false, $ctx);
    } catch (Throwable $e) { error_log('MongoDB log_activity: ' . $e->getMessage()); }
}

function login_blocked($conn, $username) { return false; }
function record_failed_login($conn, $username) {}
function clear_failed_logins($conn, $username) {}

// Calls Stored Procedure sp_record_pin_attempt (BR9: locks account after 3 wrong PINs)
function verify_pin_attempt($conn, $accId, $pin) {
    $stmt = $conn->prepare('SELECT pin_hash, pin_attempts, status FROM accounts WHERE acc_id = ?');
    $stmt->bind_param('i', $accId); $stmt->execute();
    $me = $stmt->get_result()->fetch_assoc();
    if (!$me) return 'Account not found.';
    if ($me['status'] === 'locked') return 'BR9: Your account is locked after 3 wrong PIN attempts.';
    if (empty($me['pin_hash'])) return 'Create your PIN first.';

    $ok = password_verify($pin, $me['pin_hash']) ? 1 : 0;
    $call = $conn->prepare('CALL sp_record_pin_attempt(?, ?, @out_status)');
    $call->bind_param('ii', $accId, $ok);
    $call->execute();
    $call->close();
    while ($conn->more_results()) { $conn->next_result(); }

    $newStatus = $conn->query('SELECT @out_status AS st')->fetch_assoc()['st'] ?? $me['status'];
    if ($ok === 1) return null;

    $left = max(0, 2 - (int)$me['pin_attempts']);
    log_activity($conn, $_SESSION['user_id'] ?? null, $newStatus === 'locked' ? 'pin_locked' : 'pin_failed',
        $newStatus === 'locked' ? 'Locked after 3 wrong PIN tries' : "$left tries left", ['attempts_left' => $left]);
    return $newStatus === 'locked' ? 'BR9: Account locked after 3 wrong PIN attempts.' : "Incorrect PIN. $left tries left.";
}

function check_pin($conn, $accId, $pin) {
    return verify_pin_attempt($conn, $accId, $pin);
}