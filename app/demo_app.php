<?php
// DEMO partner app: pretends to be Spotify, Netflix, etc. It is NOT the real service.
// Flow: choose a plan -> checkout -> "Pay with Ease Bank" -> the bank asks for your PIN (bank_pay.php).
date_default_timezone_set('Asia/Manila');
require_once __DIR__ . '/api/session.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/demo_data.php';
header('Cache-Control: no-store');

function h($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function money($n) { return '₱' . number_format((float)$n, 2); }

$accId  = (int)($_SESSION['acc_id'] ?? 0);
$app    = (string)($_GET['app'] ?? '');
$planId = (string)($_GET['plan'] ?? '');
$billId = (int)($_GET['bill'] ?? 0);

// "Pay with Ease Bank": create a checkout (price comes from the server catalog) and send the user to the bank
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $accId) {
    $pa = (string)($_POST['app'] ?? ''); $pl = (string)($_POST['plan'] ?? '');
    if (isset(PARTNERS[$pa]['plans'][$pl])) {
        [$planName, $price] = PARTNERS[$pa]['plans'][$pl];
        $token = bin2hex(random_bytes(16));
        $stmt = $conn->prepare('INSERT INTO checkout_sessions (token, acc_id, provider, plan_id, plan_name, amount) VALUES (?, ?, ?, ?, ?, ?)');
        $stmt->bind_param('sisssd', $token, $accId, $pa, $pl, $planName, $price);
        $stmt->execute();
        header('Location: bank_pay.php?t=' . $token);
        exit;
    }
    header('Location: demo_app.php'); exit;
}

$me = null; $bill = null; $payments = [];
if ($accId) {
    $stmt = $conn->prepare('SELECT u.name, a.account_number, a.balance FROM accounts a JOIN users u ON u.user_ID = a.user_id WHERE a.acc_id = ?');
    $stmt->bind_param('i', $accId); $stmt->execute();
    $me = $stmt->get_result()->fetch_assoc();

    if ($billId) {
        $stmt = $conn->prepare('SELECT * FROM subscriptions WHERE sub_id = ? AND acc_id = ?');
        $stmt->bind_param('ii', $billId, $accId); $stmt->execute();
        $bill = $stmt->get_result()->fetch_assoc();
        if ($bill && $bill['provider']) $app = $bill['provider'];
    } elseif (isset(PARTNERS[$app])) {
        $stmt = $conn->prepare('SELECT * FROM subscriptions WHERE provider = ? AND acc_id = ?');
        $stmt->bind_param('si', $app, $accId); $stmt->execute();
        $bill = $stmt->get_result()->fetch_assoc();
    }
    if ($bill) {
        $stmt = $conn->prepare('SELECT amount, reference, next_due, paid_at FROM biller_payments WHERE sub_id = ? AND acc_id = ? ORDER BY id DESC LIMIT 8');
        $stmt->bind_param('ii', $bill['sub_id'], $accId); $stmt->execute();
        foreach ($stmt->get_result() as $r) $payments[] = $r;
    }
}

$P = PARTNERS[$app] ?? null;
$plan = ($P && isset($P['plans'][$planId])) ? $P['plans'][$planId] : null;

$label = $tone = $note = '';
if ($bill) {
    $days = (int)(new DateTime('today'))->diff(new DateTime($bill['due_date']))->format('%r%a');
    $last = $payments[0] ?? null;
    if ($bill['status'] === 'paid')                           { $label = 'Paid';        $tone = 'bg-emerald-100 text-emerald-700'; $note = 'This one-time bill has been settled.'; }
    elseif ($last && $last['next_due'] === $bill['due_date']) { $label = 'Active';      $tone = 'bg-emerald-100 text-emerald-700'; $note = 'Payment received through Ease Bank. Your plan is active.'; }
    elseif ($days < 0)                                        { $label = 'Overdue';     $tone = 'bg-red-100 text-red-700';         $note = 'Payment is late by ' . (-$days) . ' day(s).'; }
    else                                                      { $label = 'Payment due'; $tone = 'bg-amber-100 text-amber-700';    $note = $days === 0 ? 'Due today.' : "Due in $days day(s)."; }
}
$brand = $P['color'] ?? '#2563eb';
$refresh = $bill && !$plan;   // keep the status page live, but never reload while someone is choosing/paying
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<?php if ($refresh): ?><meta http-equiv="refresh" content="6"><?php endif; ?>
<title><?php echo $P ? h($P['name']) . ' (Demo)' : 'Partner apps (Demo)'; ?></title>
<script src="https://cdn.tailwindcss.com"></script>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<style>body { font-family:'Inter',sans-serif; }</style>
</head>
<body class="bg-slate-100 text-slate-900 min-h-screen">
<div class="bg-amber-100 text-amber-900 text-xs text-center py-2 px-4 font-medium">DEMO PARTNER APP for the Ease Bank school project. Not the real service, and no real money is involved.</div>

<?php if (!$accId): ?>
<main class="max-w-md mx-auto p-6 mt-10">
  <div class="bg-white rounded-2xl shadow p-8 text-center">
    <h1 class="text-xl font-bold">Link your Ease Bank account</h1>
    <p class="text-slate-500 text-sm mt-2">Log in to Ease Bank first. This app uses it as your payment method.</p>
    <a href="login.php" class="inline-block mt-5 bg-blue-600 hover:bg-blue-500 text-white font-semibold px-6 py-3 rounded-lg">Log in to Ease Bank</a>
  </div>
</main>

<?php elseif (!$P): ?>
<main class="max-w-2xl mx-auto p-6">
  <h1 class="text-2xl font-bold mt-4">Partner apps <span class="text-slate-400 text-base font-medium">(Demo)</span></h1>
  <p class="text-sm text-slate-500 mt-1">Pick an app to subscribe and pay with Ease Bank.</p>
  <div class="grid sm:grid-cols-2 gap-4 mt-5">
  <?php foreach (PARTNERS as $k => $p): ?>
    <a href="demo_app.php?app=<?php echo h($k); ?>" class="bg-white rounded-2xl shadow p-5 flex items-center gap-4 hover:shadow-md">
      <?php echo partner_logo($k, 48); ?><div><p class="font-bold"><?php echo h($p['name']); ?></p><p class="text-xs text-slate-500"><?php echo h($p['tag']); ?></p></div></a>
  <?php endforeach; ?>
  </div>
  <a href="dashboard.php" class="inline-block mt-6 text-sm font-semibold text-blue-700">← Back to Ease Bank</a>
</main>

<?php else: ?>
<header style="background:<?php echo h($brand); ?>" class="text-white">
  <div class="max-w-2xl mx-auto px-6 py-5 flex items-center gap-4">
    <span class="bg-white/20 rounded-full p-1"><?php echo partner_logo($app, 44); ?></span>
    <div class="flex-1"><p class="text-xl font-bold"><?php echo h($P['name']); ?> <span class="font-medium opacity-80 text-base">(Demo)</span></p>
    <p class="text-xs opacity-90"><?php echo h($P['tag']); ?> &middot; Signed in as <?php echo h($me['name']); ?></p></div>
    <a href="dashboard.php" class="text-xs font-semibold bg-white/20 hover:bg-white/30 rounded-full px-4 py-2">Ease Bank</a>
  </div>
</header>

<main class="max-w-2xl mx-auto p-6 space-y-5">
<?php if ($bill): ?>
  <section class="bg-white rounded-2xl shadow p-6">
    <div class="flex items-center justify-between"><p class="font-semibold">Your subscription</p><span class="text-xs font-bold px-3 py-1 rounded-full <?php echo $tone; ?>"><?php echo h($label); ?></span></div>
    <p class="text-lg font-bold mt-2"><?php echo h($bill['plan'] ?: $bill['name']); ?></p>
    <p class="text-3xl font-bold"><?php echo money($bill['price']); ?><span class="text-base font-medium text-slate-400"><?php echo $bill['frequency'] === 'monthly' ? '/month' : ' one-time'; ?></span></p>
    <p class="text-sm text-slate-600 mt-2"><?php echo $bill['status'] === 'paid' ? 'Settled' : 'Next billing date: <b>' . h(date('M d, Y', strtotime($bill['due_date']))) . '</b>'; ?></p>
    <p class="text-sm text-slate-500"><?php echo h($note); ?></p>
    <?php if ($label !== 'Active' && $label !== 'Paid'): ?><a href="dashboard.php" class="inline-block mt-3 bg-blue-600 hover:bg-blue-500 text-white text-sm font-semibold px-5 py-2.5 rounded-lg">Pay the renewal in Ease Bank</a><?php endif; ?>
  </section>
<?php endif; ?>

<?php if ($plan): ?>
  <section class="bg-white rounded-2xl shadow p-6">
    <p class="text-lg font-bold">Checkout</p>
    <div class="flex items-center justify-between mt-4 pb-4 border-b border-slate-100">
      <div><p class="font-semibold"><?php echo h($P['name'] . ' ' . $plan[0]); ?></p><p class="text-xs text-slate-500"><?php echo h($plan[2]); ?> &middot; renews monthly</p></div>
      <p class="font-bold"><?php echo money($plan[1]); ?></p>
    </div>
    <p class="font-semibold text-sm mt-4 mb-2">Payment method</p>
    <div class="space-y-2">
      <label class="flex items-center gap-3 border-2 border-blue-600 bg-blue-50 rounded-xl p-3">
        <input type="radio" checked class="accent-blue-600">
        <span class="w-9 h-9 rounded-lg bg-[#0a3a96] text-white text-xs font-bold flex items-center justify-center">EB</span>
        <span class="flex-1"><span class="block font-semibold text-sm">Ease Bank</span><span class="block text-xs text-slate-500">Savings ****<?php echo h(substr($me['account_number'], -4)); ?> &middot; Balance <?php echo money($me['balance']); ?></span></span>
      </label>
      <div class="flex items-center gap-3 border border-slate-200 rounded-xl p-3 opacity-50"><input type="radio" disabled><span class="text-sm">Credit or debit card</span><span class="ml-auto text-xs">Not available in this demo</span></div>
    </div>
    <div class="flex items-center justify-between mt-5 pt-4 border-t border-slate-100"><span class="font-semibold">Total today</span><span class="text-xl font-bold"><?php echo money($plan[1]); ?></span></div>
    <form method="post" class="mt-4">
      <input type="hidden" name="csrf" value="<?php echo h($_SESSION['csrf'] ?? ''); ?>">
      <input type="hidden" name="app" value="<?php echo h($app); ?>"><input type="hidden" name="plan" value="<?php echo h($planId); ?>">
      <button class="w-full bg-blue-600 hover:bg-blue-500 text-white font-bold py-3.5 rounded-xl">Pay <?php echo money($plan[1]); ?> with Ease Bank</button>
    </form>
    <p class="text-xs text-slate-400 text-center mt-2">You'll confirm this payment inside Ease Bank.</p>
    <a href="demo_app.php?app=<?php echo h($app); ?>" class="block text-center text-sm font-semibold text-slate-600 mt-3">← Change plan</a>
  </section>
<?php else: ?>
  <section>
    <p class="text-lg font-bold mb-3"><?php echo $bill ? 'Change your plan' : 'Choose your plan'; ?></p>
    <div class="space-y-3">
    <?php foreach ($P['plans'] as $id => [$pn, $pp, $perk]): $cur = $bill && $bill['plan'] === $pn; ?>
      <a href="demo_app.php?app=<?php echo h($app); ?>&plan=<?php echo h($id); ?>" class="bg-white rounded-2xl shadow p-5 flex items-center gap-4 hover:shadow-md border-2 <?php echo $cur ? 'border-emerald-400' : 'border-transparent'; ?>">
        <div class="flex-1"><p class="font-bold"><?php echo h($pn); ?> <?php if ($cur): ?><span class="ml-1 text-[10px] font-bold bg-emerald-100 text-emerald-700 rounded-full px-2 py-0.5">Current plan</span><?php endif; ?></p><p class="text-xs text-slate-500"><?php echo h($perk); ?></p></div>
        <div class="text-right"><p class="font-bold"><?php echo money($pp); ?></p><p class="text-[11px] text-slate-400">per month</p></div>
        <span class="text-sm font-semibold text-white rounded-lg px-4 py-2" style="background:<?php echo h($brand); ?>">Select</span>
      </a>
    <?php endforeach; ?>
    </div>
  </section>
<?php endif; ?>

<?php if ($bill): ?>
  <section class="bg-white rounded-2xl shadow p-6">
    <p class="font-semibold mb-2">Payments received from Ease Bank</p>
    <?php if (!$payments): ?><p class="text-sm text-slate-500 py-2">No payments received yet.</p>
    <?php else: foreach ($payments as $p): ?>
      <div class="flex items-center justify-between py-3 border-b border-slate-100 last:border-0 text-sm">
        <div><p class="font-semibold">Ref <?php echo h($p['reference']); ?></p><p class="text-xs text-slate-500"><?php echo h(date('M d, Y g:i A', strtotime($p['paid_at']))); ?></p></div>
        <b class="text-emerald-600">+ <?php echo money($p['amount']); ?></b></div>
    <?php endforeach; endif; ?>
  </section>
<?php endif; ?>
</main>
<?php endif; ?>
</body>
</html>
