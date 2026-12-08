<?php
// TEMPORARY helper: shows why sign up / log in fail. Delete this file when everything works.
if (!in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true)) { http_response_code(403); exit('Only from the laptop running XAMPP.'); }
header('Content-Type: text/html; charset=utf-8');
$rows = [];
function row($ok, $what, $detail = '') { global $rows; $rows[] = [$ok, $what, $detail]; }

row(true, 'PHP version', PHP_VERSION);
foreach (['mysqli', 'mbstring', 'session'] as $ext) row(extension_loaded($ext), "PHP extension: $ext", extension_loaded($ext) ? '' : 'Enable it in php.ini');

foreach (['db.php', 'api/session.php', 'api/login.php', 'api/register.php', 'api/helpers.php', 'api/subscriptions.php', 'api/pay_bills.php',
          'api/checkout_pay.php', 'api/set_pin.php', 'api/social_login.php', 'api/balance.php', 'api/history.php', 'demo_data.php', 'auth.js', 'auth.css'] as $f) {
    row(is_file(__DIR__ . '/' . $f), "File: $f", is_file(__DIR__ . '/' . $f) ? '' : 'MISSING: copy it into the project');
}

// does db.php load cleanly (no stray output) and connect?
$conn = null;
try {
    ob_start();
    require __DIR__ . '/db.php';
    $out = ob_get_clean();
    row($out === '', 'db.php prints nothing', $out === '' ? '' : 'It prints text before the page: ' . htmlspecialchars(substr($out, 0, 200)));
    row($conn instanceof mysqli, 'db.php creates $conn', $conn instanceof mysqli ? '' : 'It must define a $conn mysqli connection');
} catch (Throwable $e) {
    ob_end_clean();
    row(false, 'db.php connection', htmlspecialchars($e->getMessage()));
}

if ($conn instanceof mysqli) {
    try {
        row(true, 'Connected to database', htmlspecialchars($conn->query('SELECT DATABASE() d')->fetch_assoc()['d'] ?? '?'));
        $need = [
          'users' => ['user_ID', 'name', 'username', 'password', 'contact_NO', 'email'],
          'accounts' => ['acc_id', 'user_id', 'account_number', 'balance', 'pin_hash', 'pin_attempts', 'status', 'created_at'],
          'transactions' => ['id', 'sender_acc_id', 'receiver_acc_id', 'amount', 'status', 'created_at', 'note'],
          'subscriptions' => ['sub_id', 'acc_id', 'name', 'price', 'due_date', 'status', 'category', 'frequency', 'app_url', 'provider', 'plan'],
          'biller_payments' => ['id', 'acc_id', 'sub_id', 'service', 'amount', 'reference', 'next_due', 'paid_at'],
          'checkout_sessions' => ['token', 'acc_id', 'provider', 'plan_id', 'plan_name', 'amount', 'status', 'reference', 'created_at'],
        ];
        foreach ($need as $t => $cols) {
            $have = [];
            $res = $conn->query("SHOW COLUMNS FROM `$t`");
            foreach ($res as $c) $have[] = $c['Field'];
            $missing = array_diff($cols, $have);
            row(!$missing, "Table $t", $missing ? 'Missing columns: ' . implode(', ', $missing) . ' (run setup_all.sql)' : '');
        }
    } catch (Throwable $e) {
        row(false, 'Database check', htmlspecialchars($e->getMessage()) . ' (a table is probably missing: run setup_all.sql)');
    }
}

// what Apache/PHP logged most recently
$log = '';
foreach ([ini_get('error_log'), 'C:/xampp/apache/logs/error.log'] as $p) {
    if ($p && is_readable($p)) {
        $fh = fopen($p, 'r'); fseek($fh, max(0, filesize($p) - 9000)); $tail = stream_get_contents($fh); fclose($fh);
        $lines = array_filter(explode("\n", $tail), fn($l) => stripos($l, 'PHP') !== false);
        $log = implode("\n", array_slice($lines, -8));
        break;
    }
}
?>
<!DOCTYPE html><html><head><meta charset="utf-8"><title>Ease Bank check</title>
<style>body{font:15px system-ui;max-width:760px;margin:30px auto;padding:0 16px}td{padding:6px 10px;border-bottom:1px solid #ddd;vertical-align:top}.ok{color:#047857}.no{color:#b91c1c;font-weight:700}pre{background:#111;color:#eee;padding:12px;overflow:auto;white-space:pre-wrap}</style></head><body>
<h2>Ease Bank check</h2><p>Delete <code>check.php</code> when everything works.</p>
<table><?php foreach ($rows as [$ok, $what, $detail]): ?>
<tr><td class="<?php echo $ok ? 'ok' : 'no'; ?>"><?php echo $ok ? 'OK' : 'PROBLEM'; ?></td><td><?php echo htmlspecialchars($what); ?></td><td><?php echo $detail; ?></td></tr>
<?php endforeach; ?></table>
<h3>Latest PHP messages in the Apache log</h3>
<pre><?php echo $log !== '' ? htmlspecialchars($log) : 'Nothing found (or the log could not be read).'; ?></pre>
</body></html>
