<?php
// Bank side of "Pay with Ease Bank": the user reviews the charge from the partner app and confirms with the PIN.
date_default_timezone_set('Asia/Manila');
require_once __DIR__ . '/api/session.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/demo_data.php';
header('Cache-Control: no-store');
if (!isset($_SESSION['acc_id'])) { header('Location: login.php'); exit; }

function h($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function money($n) { return '₱' . number_format((float)$n, 2); }

$accId = (int)$_SESSION['acc_id'];
$token = (string)($_GET['t'] ?? '');
$co = null;
if (preg_match('/^[a-f0-9]{32}$/', $token)) {
    $stmt = $conn->prepare("SELECT provider, plan_id, plan_name, amount FROM checkout_sessions WHERE token = ? AND acc_id = ? AND status = 'created' AND created_at > NOW() - INTERVAL 15 MINUTE");
    $stmt->bind_param('si', $token, $accId); $stmt->execute();
    $co = $stmt->get_result()->fetch_assoc();
    if ($co && !isset(PARTNERS[$co['provider']])) $co = null;
}
$stmt = $conn->prepare('SELECT balance, account_number FROM accounts WHERE acc_id = ?');
$stmt->bind_param('i', $accId); $stmt->execute();
$acc = $stmt->get_result()->fetch_assoc();
$short = $co && (float)$acc['balance'] < (float)$co['amount'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Confirm payment - Ease Bank</title>
<script src="https://cdn.tailwindcss.com"></script>
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<style>
  body { font-family:'Plus Jakarta Sans',sans-serif; background:linear-gradient(135deg,#020b2d 0%,#061954 50%,#030b2c 100%); }
  .field { width:100%; background:#1e293b; border:1px solid #334155; border-radius:.5rem; padding:.75rem 1rem; color:#fff; }
  .field:focus { outline:none; border-color:#3b82f6; }
</style>
</head>
<body class="text-white min-h-screen flex items-center justify-center p-4">
<div class="w-full max-w-md">
  <p class="text-center text-2xl font-extrabold text-sky-400 mb-4">Ease <span class="text-white">Bank</span> <span class="block text-xs font-semibold text-blue-200 tracking-widest mt-1">SECURE PAYMENT</span></p>
  <div class="bg-slate-900 border border-blue-500/30 rounded-2xl p-7 shadow-2xl">
<?php if (!$co): ?>
    <h1 class="text-xl font-bold text-center">This payment is no longer available</h1>
    <p class="text-sm text-slate-300 text-center mt-2">It may have expired, been paid already, or belong to another account.</p>
    <a href="dashboard.php" class="block text-center mt-5 bg-blue-600 hover:bg-blue-500 py-3 rounded-lg font-bold">Back to Ease Bank</a>
<?php else: $P = PARTNERS[$co['provider']]; ?>
    <h1 class="text-xl font-bold text-center">Confirm payment</h1>
    <div class="flex items-center gap-4 mt-5 bg-white/5 border border-white/10 rounded-xl p-4">
      <?php echo partner_logo($co['provider'], 48); ?>
      <div class="flex-1 min-w-0"><p class="font-bold truncate"><?php echo h($P['name']); ?> (Demo)</p><p class="text-xs text-slate-300 truncate"><?php echo h($co['plan_name']); ?> &middot; monthly</p></div>
      <p class="text-lg font-extrabold"><?php echo money($co['amount']); ?></p>
    </div>
    <div class="mt-4 text-sm space-y-1">
      <p class="flex justify-between"><span class="text-slate-300">Pay from</span><span>Savings ****<?php echo h(substr($acc['account_number'], -4)); ?></span></p>
      <p class="flex justify-between"><span class="text-slate-300">Current balance</span><span><?php echo money($acc['balance']); ?></span></p>
      <p class="flex justify-between"><span class="text-slate-300">Balance after paying</span><b class="<?php echo $short ? 'text-red-400' : ''; ?>"><?php echo money((float)$acc['balance'] - (float)$co['amount']); ?></b></p>
    </div>
<?php if ($short): ?>
    <p class="text-sm mt-4 bg-red-500/10 border border-red-400/50 text-red-200 rounded-lg p-3">Your balance isn't enough for this payment.</p>
<?php endif; ?>
    <input id="pin" type="password" inputmode="numeric" maxlength="4" class="field text-center text-2xl tracking-[.5em] mt-5" placeholder="PIN" <?php echo $short ? 'disabled' : ''; ?>>
    <p id="msg" class="text-sm text-red-400 text-center mt-2 min-h-[1.25rem]"></p>
    <div class="flex gap-3 mt-3">
      <a href="demo_app.php?app=<?php echo h($co['provider']); ?>&plan=<?php echo h($co['plan_id']); ?>" class="flex-1 text-center bg-slate-800 hover:bg-slate-700 py-3 rounded-lg font-semibold">Cancel</a>
      <button id="go" onclick="pay()" <?php echo $short ? 'disabled' : ''; ?> class="flex-1 bg-blue-600 hover:bg-blue-500 disabled:opacity-40 disabled:cursor-not-allowed py-3 rounded-lg font-bold">Pay <?php echo money($co['amount']); ?></button>
    </div>
    <p class="text-[11px] text-slate-400 text-center mt-4">Demo payment: no real money moves. You'll return to Ease Bank after confirming.</p>
<?php endif; ?>
  </div>
</div>
<script>
const CSRF = <?php echo json_encode($_SESSION['csrf'] ?? ''); ?>, T = <?php echo json_encode($token); ?>;
async function pay() {
  const msg = document.getElementById('msg'), go = document.getElementById('go');
  go.disabled = true;
  let r;
  try {
    const res = await fetch('api/checkout_pay.php', {method: 'POST', body: new URLSearchParams({t: T, pin: document.getElementById('pin').value, csrf: CSRF})});
    r = await res.json();
  } catch (e) { r = {success: false, message: 'Something went wrong. Please try again.'}; }
  if (r.success) { location = 'dashboard.php?paid=' + encodeURIComponent(r.reference); return; }
  msg.textContent = r.message; document.getElementById('pin').value = ''; go.disabled = false;
}
document.getElementById('pin')?.addEventListener('keydown', e => { if (e.key === 'Enter') pay(); });
</script>
</body>
</html>
