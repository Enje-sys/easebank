<?php
require_once __DIR__ . '/api/session.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/demo_data.php';
date_default_timezone_set('Asia/Manila');
header('Cache-Control: no-store');   // Back button can't show this page after logout
if (!isset($_SESSION['acc_id'])) { header('Location: login.php'); exit; }

// receipt after coming back from a partner app payment (?paid=REFERENCE)
$paid = null;
if (isset($_GET['paid']) && preg_match('/^EB[A-F0-9]{8}$/', $_GET['paid'])) {
    $st = $conn->prepare("SELECT provider, plan_name, amount, reference FROM checkout_sessions WHERE reference = ? AND acc_id = ? AND status = 'paid'");
    $st->bind_param('si', $_GET['paid'], $_SESSION['acc_id']);
    $st->execute();
    $paid = $st->get_result()->fetch_assoc() ?: null;
    if ($paid) { $paid['merchant'] = PARTNERS[$paid['provider']]['name'] ?? $paid['provider']; $paid['logo'] = partner_logo($paid['provider'], 52); }
}
$logos = [];
foreach (PARTNERS as $k => $_p) { $logos[$k] = partner_logo($k, 36); }
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Ease Bank - Dashboard</title>
<script src="https://cdn.tailwindcss.com"></script>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js" defer></script>
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<style>
  body { font-family:'Plus Jakarta Sans',sans-serif; background:#031a57; }
  .view.hidden { display:none !important; }
  .glass { background:rgba(255,255,255,.08); border:1px solid rgba(255,255,255,.12); border-radius:1rem; }
  .field { width:100%; background:#1e293b; border:1px solid #334155; border-radius:.5rem; padding:.75rem 1rem; color:#fff; }
  .field:focus { outline:none; border-color:#3b82f6; }
  .nav-btn { display:flex; align-items:center; gap:.9rem; width:100%; padding:.65rem 1rem; border-radius:.6rem; font-weight:600; font-size:.9rem; color:#dbe7ff; text-align:left; }
  .nav-btn:hover { background:rgba(255,255,255,.08); }
  .nav-btn.active { background:#1356c9; color:#fff; box-shadow:0 0 0 1px rgba(255,255,255,.3); }
  .nav-btn svg { width:1.15rem; height:1.15rem; fill:none; stroke:currentColor; stroke-width:2; stroke-linecap:round; stroke-linejoin:round; flex:none; }
  .nav-btn.mob { width:auto; white-space:nowrap; padding:.5rem .9rem; background:rgba(255,255,255,.08); }
  .nav-btn.mob.active { background:#1356c9; }
  summary { list-style:none; } summary::-webkit-details-marker { display:none; }
  .heading { display:flex; align-items:center; gap:1rem; margin-bottom:.75rem; }
  .heading h2 { font-weight:600; white-space:nowrap; } .heading i { flex:1; height:1px; background:rgba(255,255,255,.3); }
@media print {
  body { background:#fff !important; color:#000 !important; }
  aside, header, #mobNav, .no-print, #toast, #pendingStrip, #frozenStrip { display:none !important; }
  .view.hidden { display:none !important; }
  .glass { background:#fff !important; border:1px solid #ccc !important; color:#000 !important; }
  .glass *, li, p, h2 { color:#000 !important; border-color:#ccc !important; }
  canvas { max-width:100% !important; }
}
</style>
</head>
<body class="text-white">
<div class="flex min-h-screen">

  <!-- Sidebar -->
  <aside class="hidden lg:flex w-60 shrink-0 flex-col bg-[#0a3396] p-4 sticky top-0 h-screen">
    <div class="text-3xl font-extrabold px-3 py-3 text-sky-400">Ease <span class="text-white">Bank</span></div>
    <nav id="sideNav" class="mt-3 space-y-1 flex-1 overflow-y-auto"></nav>
    <div class="bg-white text-slate-800 rounded-2xl p-4 mt-3">
      <p class="font-bold text-sm">Need Help?</p>
      <p class="text-xs text-slate-500 mt-1">Our support team is always here for you.</p>
      <button onclick="toast('Support chat is coming soon.')" class="w-full mt-3 bg-blue-700 hover:bg-blue-600 text-white font-bold text-sm py-2.5 rounded-lg">Contact Us</button>
    </div>
  </aside>

  <div class="flex-1 min-w-0">
    <!-- Top bar -->
    <header class="flex items-center gap-3 px-4 sm:px-8 pt-5 pb-3">
      <span class="lg:hidden hidden sm:inline text-xl font-extrabold text-sky-400">Ease <span class="text-white">Bank</span></span>
      <input id="search" placeholder="Search transactions..." class="min-w-0 flex-1 max-w-md rounded-full bg-white/10 border border-white/15 px-5 py-2.5 text-sm placeholder-slate-300 focus:outline-none focus:border-sky-400">
      <div class="ml-auto flex items-center gap-3">
        <button onclick="show('transfer')" class="relative w-10 h-10 rounded-full glass flex items-center justify-center" aria-label="Notifications">
          <svg class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9M10 21a2 2 0 0 0 4 0"/></svg>
          <span id="bellDot" class="hidden absolute top-2 right-2.5 w-2.5 h-2.5 bg-red-500 rounded-full"></span>
        </button>
        <div class="glass flex items-center gap-3 pl-2 pr-4 py-1.5 !rounded-xl">
          <div id="avatar" class="w-9 h-9 rounded-full bg-slate-200 text-slate-600 font-bold flex items-center justify-center"></div>
          <div class="leading-tight hidden sm:block"><p id="chipAcc" class="text-xs font-bold tracking-wider"></p><p id="chipName" class="text-[11px] text-slate-300 uppercase"></p></div>
        </div>
      </div>
    </header>
    <nav id="mobNav" class="lg:hidden flex gap-2 overflow-x-auto px-4 pb-3"></nav>

    <main class="px-4 sm:px-8 pb-12 pt-2">

      <!-- HOME -->
      <section id="v-home" class="view grid xl:grid-cols-[minmax(0,1fr)_22rem] gap-6">
        <div class="space-y-6 min-w-0">
          <div class="relative overflow-hidden rounded-2xl p-7 bg-gradient-to-r from-[#0b3f9f] to-[#0a3a96] border border-white/10 min-h-[9.5rem]">
            <svg class="absolute right-0 bottom-0 h-full" viewBox="0 0 260 120" preserveAspectRatio="xMaxYMax meet"><polygon points="0,120 90,30 130,70 170,10 260,120" fill="rgba(255,255,255,.2)"/><polygon points="90,120 150,60 200,120" fill="rgba(255,255,255,.12)"/></svg>
            <p class="text-xs font-bold text-sky-300 tracking-wide">MY DASHBOARD</p>
            <h1 id="welcome" class="text-2xl sm:text-3xl font-extrabold mt-1">Welcome Back</h1>
            <p class="text-sm text-slate-200 mt-3 relative">Here's your account overview.</p>
          </div>

          <button id="frozenStrip" onclick="show('settings')" class="hidden w-full text-left bg-red-500/15 border border-red-400/50 text-red-100 rounded-xl px-4 py-3 text-sm font-semibold">Your account is frozen, so payments are blocked. Tap to unfreeze it.</button>

          <button id="pendingStrip" onclick="show('transfer')" class="hidden w-full text-left bg-amber-500/15 border border-amber-400/50 text-amber-100 rounded-xl px-4 py-3 text-sm font-semibold"></button>

          <div>
            <div class="heading"><h2>Balance</h2><i></i></div>
            <div class="grid sm:grid-cols-2 gap-5">
              <div class="rounded-2xl p-5 bg-gradient-to-br from-[#0b52d6] to-[#0a3a9f] shadow-xl border border-white/10">
                <p class="font-bold">Savings</p>
                <p class="text-xs text-blue-100 mt-1">Available balance:</p>
                <div class="flex items-center justify-between mt-1">
                  <p id="balance" class="text-2xl font-bold">₱ ...</p>
                  <button onclick="toggleEye()" aria-label="Show or hide balance"><svg class="w-6 h-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M2 12s4-7 10-7 10 7 10 7-4 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/></svg></button>
                </div>
                <div class="h-px bg-white/30 my-3"></div>
                <div class="flex items-center justify-between text-sm">
                  <button onclick="toast('Card management is coming soon.')" class="font-semibold">▭ Manage card</button>
                  <button onclick="show('transfer')" class="w-9 h-9 rounded-full bg-white text-blue-700 font-bold text-xl leading-none" aria-label="Send money">+</button>
                </div>
                <p class="text-xs text-blue-100 mt-3">Account no. <span id="accno" class="font-mono font-semibold text-white"></span></p>
              </div>
              <div class="rounded-2xl p-5 bg-gradient-to-br from-[#4f44e0] to-[#3a2fc0] shadow-xl border border-white/10">
                <p class="font-bold">Credit</p>
                <p class="text-xs text-indigo-100 mt-1">Available balance:</p>
                <p class="text-2xl font-bold mt-1">₱ ******</p>
                <div class="h-px bg-white/30 my-3"></div>
                <div class="flex items-center justify-between text-sm">
                  <span class="font-semibold">▭ Manage card</span>
                  <button onclick="toast('Credit cards are coming soon.')" class="bg-white text-indigo-700 font-bold text-xs px-4 py-1.5 rounded-full">View</button>
                </div>
              </div>
            </div>
          </div>
        </div>

        <div class="space-y-6 min-w-0">
          <div class="rounded-2xl p-6 bg-gradient-to-br from-blue-500 to-indigo-700 shadow-xl border border-white/10 flex items-center justify-between">
            <div><p class="font-bold">Your Security</p><p class="font-bold">Our Priority</p><p class="text-[11px] text-blue-100 mt-3 max-w-[10rem]">We keep your account safe and secure.</p></div>
            <div class="w-16 h-16 rounded-full bg-white/20 flex items-center justify-center"><svg class="w-8 h-8" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3l8 3v6c0 5-3.5 8-8 9-4.5-1-8-4-8-9V6z"/><path d="M8.5 12l2.5 2.5L15.5 10"/></svg></div>
          </div>
          <div>
            <div class="heading"><h2>Upcoming Payments</h2><i></i><button onclick="openBills()" class="bg-white text-blue-700 text-xs font-bold px-3 py-1.5 rounded-full">See more</button></div>
            <div id="upcoming" class="grid grid-cols-2 gap-4"></div>
          </div>
        </div>

        <div class="xl:col-span-2">
          <div class="flex items-center justify-between mb-1">
            <h2 class="text-xl font-bold">Recent Transactions</h2>
            <button onclick="show('history')" class="bg-blue-600/80 hover:bg-blue-500 text-xs font-bold px-4 py-2 rounded-full">View All</button>
          </div>
          <ul id="recent"></ul>
        </div>
      </section>

      <!-- TRANSFER -->
      <section id="v-transfer" class="view hidden grid lg:grid-cols-2 gap-6 max-w-5xl">
        <div class="glass p-6">
          <h2 class="text-lg font-bold mb-4">Send money</h2>
          <div class="flex gap-2">
            <input id="recvNo" inputmode="numeric" maxlength="10" class="field" placeholder="Receiver's 10-digit account number">
            <button onclick="findReceiver()" class="bg-blue-600 hover:bg-blue-500 px-5 rounded-lg font-semibold">Find</button>
          </div>
          <p id="recvMsg" class="text-sm mt-2 min-h-[1.25rem]"></p>
          <p id="shield" class="hidden text-sm mt-2 bg-amber-500/10 border border-amber-400/50 text-amber-200 rounded-lg p-3">You haven't sent money to this account before. Check the name and number are right before you continue.</p>
          <input id="amount" type="number" min="0.01" step="0.01" class="field mt-3" placeholder="Amount (₱)" disabled>
          <button id="sendBtn" onclick="openPin()" disabled class="w-full mt-4 bg-blue-600 hover:bg-blue-500 disabled:opacity-40 disabled:cursor-not-allowed py-3 rounded-lg font-bold">Send money</button>
        </div>
        <div class="glass p-6 self-start">
          <h2 class="text-lg font-bold mb-2">Waiting for you</h2>
          <ul id="pending" class="divide-y divide-white/10"></ul>
        </div>
      </section>

      <!-- HISTORY -->
      <section id="v-history" class="view hidden max-w-5xl">
        <div class="flex flex-wrap items-center justify-between gap-3 mb-3 no-print">
          <h2 class="text-xl font-bold">Transactions &amp; Reports</h2>
          <div id="hTabs" class="flex gap-2 text-xs font-bold"></div>
        </div>

        <div id="tab-tx">
          <div class="flex flex-wrap items-center justify-between gap-2 mb-1 no-print">
            <div id="filters" class="flex gap-2 text-xs font-bold"></div>
            <a href="api/export.php?type=transactions" class="text-xs font-bold bg-white/10 hover:bg-white/20 rounded-full px-4 py-2">Download CSV</a>
          </div>
          <ul id="history"></ul>
        </div>

        <div id="tab-sum" class="hidden">
          <div id="sumCards" class="grid grid-cols-2 lg:grid-cols-4 gap-3"></div>
          <div class="grid lg:grid-cols-2 gap-4 mt-4">
            <div class="glass p-4"><p class="font-semibold text-sm mb-2">Money in and out (last 6 months)</p><canvas id="chMonthly" height="220"></canvas></div>
            <div class="glass p-4"><p class="font-semibold text-sm mb-2">Savings balance over time</p><canvas id="chBalance" height="220"></canvas></div>
          </div>
          <p id="chartNote" class="hidden text-xs text-amber-200 mt-2">Charts could not load. Check your internet connection and reload.</p>
          <div class="grid lg:grid-cols-2 gap-4 mt-4">
            <div class="glass p-4"><p class="font-semibold text-sm mb-1">Top recipients</p><ul id="topRec"></ul></div>
            <div class="glass p-4"><p class="font-semibold text-sm mb-1">Bills paid by category</p><ul id="catList"></ul></div>
          </div>
          <div class="flex flex-wrap gap-2 mt-4 no-print">
            <button onclick="window.print()" class="text-xs font-bold bg-blue-600 hover:bg-blue-500 rounded-full px-5 py-2.5">Print / Save as PDF</button>
            <a href="api/export.php?type=transactions" class="text-xs font-bold bg-white/10 hover:bg-white/20 rounded-full px-5 py-2.5">Download CSV (Excel)</a>
          </div>
        </div>

        <div id="tab-act" class="hidden">
          <div class="flex justify-between items-center mb-1 no-print">
            <p class="text-xs text-slate-300">Your sign-ins, payments and security changes.</p>
            <a href="api/export.php?type=activity" class="text-xs font-bold bg-white/10 hover:bg-white/20 rounded-full px-4 py-2">Download CSV</a>
          </div>
          <ul id="actList"></ul>
        </div>
      </section>

      <!-- SETTINGS -->
      <section id="v-settings" class="view hidden max-w-3xl grid gap-5">
        <h2 class="text-xl font-bold">Settings</h2>
        <div class="glass p-6 space-y-3">
          <h3 class="font-bold">Profile</h3>
          <p class="text-xs text-slate-300">Username: <b id="pfUser"></b> &middot; Member since <span id="pfSince"></span></p>
          <input id="pfName" class="field" placeholder="Full name" maxlength="100">
          <input id="pfEmail" type="email" class="field" placeholder="Email" maxlength="100">
          <input id="pfContact" class="field" placeholder="Contact number" maxlength="15">
          <p id="pfMsg" class="text-sm min-h-[1.25rem]"></p>
          <button onclick="saveProfile()" class="bg-blue-600 hover:bg-blue-500 px-6 py-2.5 rounded-lg font-bold">Save profile</button>
        </div>
        <div class="glass p-6 space-y-3">
          <h3 class="font-bold">Change password</h3>
          <input id="pwCur" type="password" class="field" placeholder="Current password" autocomplete="current-password">
          <input id="pwNew" type="password" class="field" placeholder="New password (at least 8 characters)" autocomplete="new-password">
          <input id="pwNew2" type="password" class="field" placeholder="Confirm new password" autocomplete="new-password">
          <p id="pwMsg" class="text-sm min-h-[1.25rem]"></p>
          <button onclick="changePassword()" class="bg-blue-600 hover:bg-blue-500 px-6 py-2.5 rounded-lg font-bold">Change password</button>
        </div>
        <div class="glass p-6 space-y-3">
          <h3 class="font-bold">Change PIN</h3>
          <input id="pnCur" type="password" inputmode="numeric" maxlength="4" class="field" placeholder="Current PIN">
          <input id="pnNew" type="password" inputmode="numeric" maxlength="4" class="field" placeholder="New 4-digit PIN">
          <input id="pnNew2" type="password" inputmode="numeric" maxlength="4" class="field" placeholder="Confirm new PIN">
          <p id="pnMsg" class="text-sm min-h-[1.25rem]"></p>
          <button onclick="changePin()" class="bg-blue-600 hover:bg-blue-500 px-6 py-2.5 rounded-lg font-bold">Change PIN</button>
        </div>
        <div class="glass p-6 space-y-3">
          <h3 class="font-bold">Account safety</h3>
          <p id="fzText" class="text-sm text-slate-300"></p>
          <input id="fzPin" type="password" inputmode="numeric" maxlength="4" class="field hidden" placeholder="PIN to unfreeze">
          <p id="fzMsg" class="text-sm min-h-[1.25rem]"></p>
          <button id="fzBtn" onclick="toggleFreeze()" class="bg-red-600/80 hover:bg-red-500 px-6 py-2.5 rounded-lg font-bold"></button>
        </div>
      </section>
    </main>
  </div>
</div>

<!-- PIN modal -->
<div id="pinModal" class="fixed inset-0 bg-slate-950/80 backdrop-blur-sm z-50 hidden items-center justify-center p-4">
  <div class="bg-slate-900 border border-blue-500/30 rounded-2xl p-8 w-full max-w-sm">
    <h2 class="text-xl font-bold text-center">Confirm transfer</h2>
    <p id="pinSummary" class="text-slate-300 text-sm text-center mt-1 mb-5"></p>
    <input id="pin" type="password" inputmode="numeric" maxlength="4" class="field text-center text-2xl tracking-[.5em]" placeholder="PIN">
    <p id="pinMsg" class="text-sm text-red-400 text-center mt-2 min-h-[1.25rem]"></p>
    <div class="flex gap-3 mt-4">
      <button onclick="closePin()" class="flex-1 bg-slate-800 hover:bg-slate-700 py-3 rounded-lg font-semibold">Cancel</button>
      <button onclick="confirmTransfer()" class="flex-1 bg-blue-600 hover:bg-blue-500 py-3 rounded-lg font-bold">Confirm</button>
    </div>
  </div>
</div>

<!-- Payment modal (create / edit) -->
<div id="subModal" class="fixed inset-0 bg-slate-950/80 backdrop-blur-sm z-50 hidden items-center justify-center p-4">
  <div class="bg-slate-900 border border-blue-500/30 rounded-2xl p-8 w-full max-w-sm space-y-3">
    <h2 id="subTitle" class="text-xl font-bold text-center">Add payment</h2>
    <input id="subName" maxlength="100" class="field" placeholder="Name (e.g. Netflix)">
    <input id="subPrice" type="number" min="0.01" step="0.01" class="field" placeholder="Price (₱)">
    <input id="subDue" type="date" class="field">
    <input id="subCat" list="cats" maxlength="40" class="field" placeholder="Category (optional)">
    <datalist id="cats"><option value="Subscription"><option value="Utilities"><option value="Internet &amp; Postpaid"><option value="Insurance"><option value="Other"></datalist>
    <select id="subFreq" class="field"><option value="monthly">Repeats monthly</option><option value="once">One-time</option></select>
    <input id="subUrl" type="url" maxlength="255" class="field" placeholder="App link (optional, blank = demo app)">
    <p id="subMsg" class="text-sm text-red-400 text-center min-h-[1.25rem]"></p>
    <div class="flex gap-3">
      <button onclick="closeSub()" class="flex-1 bg-slate-800 hover:bg-slate-700 py-3 rounded-lg font-semibold">Cancel</button>
      <button onclick="saveSub()" class="flex-1 bg-blue-600 hover:bg-blue-500 py-3 rounded-lg font-bold">Save</button>
    </div>
  </div>
</div>

<!-- Upcoming Payments modal -->
<div id="billsModal" class="fixed inset-0 bg-slate-950/70 backdrop-blur-md z-40 hidden items-center justify-center p-4">
  <div class="w-full max-w-lg rounded-3xl bg-gradient-to-b from-[#12358f] to-[#0b2670] border border-white/15 shadow-2xl p-6 max-h-[90vh] flex flex-col">
    <div class="flex items-start justify-between">
      <div><h2 class="text-xl font-bold">Upcoming Payments</h2><p class="text-xs text-slate-300 mt-0.5">Subscriptions and bills due soon</p></div>
      <button onclick="closeBills()" class="w-8 h-8 rounded-full bg-white/10 hover:bg-white/20" aria-label="Close">✕</button>
    </div>
    <div class="flex items-center justify-between gap-2 mt-4 text-xs">
      <label class="flex items-center gap-2 cursor-pointer font-semibold"><input id="selAll" type="checkbox" class="w-4 h-4 accent-blue-500" onchange="selectAll(this.checked)"> Select all</label>
      <span id="billsSummary" class="text-slate-300"></span>
      <button onclick="openLink()" class="bg-white/10 hover:bg-white/20 px-3 py-1.5 rounded-full font-bold">+ Link app</button>
    </div>
    <div id="billsBody" class="mt-3 overflow-y-auto space-y-2 pr-1 pb-14 min-h-[8rem]"></div>
    <div id="payBar" class="hidden mt-2 flex items-center justify-between gap-3 bg-blue-600/30 border border-blue-400/40 rounded-xl px-4 py-3 text-sm">
      <span id="payBarText" class="font-semibold"></span>
      <button onclick="startPay([...sel])" class="bg-blue-600 hover:bg-blue-500 px-4 py-2 rounded-lg font-bold">Pay selected</button>
    </div>
    <div class="grid grid-cols-2 gap-3 mt-4">
      <button id="calBtn" onclick="toggleCal()" class="bg-white/10 hover:bg-white/20 py-3 rounded-xl font-semibold">View Calendar</button>
      <button onclick="closeBills()" class="bg-blue-600 hover:bg-blue-500 py-3 rounded-xl font-bold">Close</button>
    </div>
  </div>
</div>

<!-- Link an app -->
<div id="linkModal" class="fixed inset-0 bg-slate-950/80 backdrop-blur-sm z-50 hidden items-center justify-center p-4">
  <div class="w-full max-w-md rounded-3xl bg-gradient-to-b from-[#12358f] to-[#0b2670] border border-white/15 shadow-2xl p-6">
    <div class="flex items-start justify-between">
      <div><h2 class="text-xl font-bold">Link an app</h2><p class="text-xs text-slate-300 mt-0.5">You'll pick a plan in the app, then come back here to confirm the payment.</p></div>
      <button onclick="closeLink()" class="w-8 h-8 rounded-full bg-white/10 hover:bg-white/20" aria-label="Close">✕</button>
    </div>
    <div class="grid grid-cols-2 gap-3 mt-5">
<?php foreach (PARTNERS as $k => $p): ?>
      <a href="demo_app.php?app=<?php echo htmlspecialchars($k); ?>" class="rounded-2xl bg-white/10 hover:bg-white/20 border border-white/15 p-4 flex flex-col items-center gap-2 text-center">
        <?php echo partner_logo($k, 52); ?>
        <span class="font-semibold text-sm"><?php echo htmlspecialchars($p['name']); ?></span>
        <span class="text-[11px] text-slate-300"><?php echo htmlspecialchars($p['tag']); ?></span>
      </a>
<?php endforeach; ?>
    </div>
    <p class="text-[11px] text-slate-400 text-center mt-4">Demo partner apps. No real accounts or money are involved.</p>
    <button onclick="closeLink(); openSub()" class="block mx-auto mt-3 text-xs text-slate-300 underline">Add a bill manually instead</button>
  </div>
</div>

<!-- Payment successful (after returning from a partner app) -->
<div id="paidModal" class="fixed inset-0 bg-slate-950/80 backdrop-blur-sm z-50 hidden items-center justify-center p-4">
  <div class="bg-slate-900 border border-blue-500/30 rounded-2xl p-7 w-full max-w-sm text-center">
    <div class="w-14 h-14 mx-auto rounded-full bg-emerald-500/20 text-emerald-300 flex items-center justify-center text-3xl">✓</div>
    <h2 class="text-xl font-bold mt-3">Payment successful</h2>
    <div class="flex items-center gap-3 justify-center mt-4"><span id="paidLogo"></span>
      <div class="text-left"><p id="paidMerchant" class="font-bold"></p><p id="paidPlan" class="text-xs text-slate-300"></p></div></div>
    <p id="paidAmount" class="text-3xl font-extrabold mt-3"></p>
    <div class="mt-4 text-sm space-y-1 border-t border-white/10 pt-3">
      <p class="flex justify-between"><span class="text-slate-300">Reference</span><span id="paidRef" class="font-mono"></span></p>
      <p class="flex justify-between"><span class="text-slate-300">Savings balance now</span><b id="paidBal"></b></p>
    </div>
    <p class="text-xs text-slate-400 mt-3">It's in your transaction history and under Upcoming Payments.</p>
    <a id="paidBack" href="#" class="block mt-4 bg-white/10 hover:bg-white/20 py-3 rounded-lg font-semibold text-sm">Back to the app</a>
    <button onclick="closePaid()" class="w-full mt-2 bg-blue-600 hover:bg-blue-500 py-3 rounded-lg font-bold">Done</button>
  </div>
</div>

<!-- Create a PIN (accounts made with the demo Google/Apple sign-in) -->
<div id="pinSetupModal" class="fixed inset-0 bg-slate-950/90 backdrop-blur-sm z-[60] hidden items-center justify-center p-4">
  <div class="bg-slate-900 border border-blue-500/30 rounded-2xl p-8 w-full max-w-sm space-y-3">
    <h2 class="text-xl font-bold text-center">Create your PIN</h2>
    <p class="text-sm text-slate-300 text-center">You'll use it to confirm every payment.</p>
    <input id="spPin" type="password" inputmode="numeric" maxlength="4" class="field text-center text-2xl tracking-[.5em]" placeholder="PIN">
    <input id="spPin2" type="password" inputmode="numeric" maxlength="4" class="field text-center text-2xl tracking-[.5em]" placeholder="Confirm">
    <p id="spMsg" class="text-sm text-red-400 text-center min-h-[1.25rem]"></p>
    <button onclick="savePin()" class="w-full bg-blue-600 hover:bg-blue-500 py-3 rounded-lg font-bold">Save PIN</button>
  </div>
</div>

<!-- Pay confirmation -->
<div id="payModal" class="fixed inset-0 bg-slate-950/80 backdrop-blur-sm z-50 hidden items-center justify-center p-4">
  <div class="bg-slate-900 border border-blue-500/30 rounded-2xl p-7 w-full max-w-md">
    <div id="payReview">
      <h2 class="text-xl font-bold text-center">Confirm payment</h2>
      <ul id="payList" class="mt-4 divide-y divide-white/10 text-sm max-h-44 overflow-y-auto"></ul>
      <div class="mt-3 pt-3 border-t border-white/20 text-sm space-y-1">
        <p class="flex justify-between"><span class="text-slate-300">Total</span><b id="payTotal"></b></p>
        <p class="flex justify-between"><span class="text-slate-300">Current balance</span><span id="payBal"></span></p>
        <p class="flex justify-between"><span class="text-slate-300">Balance after paying</span><span id="payAfter"></span></p>
      </div>
      <p id="payWarn" class="hidden text-sm mt-3 bg-red-500/10 border border-red-400/50 text-red-200 rounded-lg p-3">Your balance isn't enough for this total. Remove a bill or add funds first.</p>
      <input id="payPin" type="password" inputmode="numeric" maxlength="4" class="field text-center text-2xl tracking-[.5em] mt-4" placeholder="PIN">
      <p id="payMsg" class="text-sm text-red-400 text-center mt-2 min-h-[1.25rem]"></p>
      <div class="flex gap-3 mt-3">
        <button onclick="closePay()" class="flex-1 bg-slate-800 hover:bg-slate-700 py-3 rounded-lg font-semibold">Cancel</button>
        <button id="payBtn" onclick="confirmPay()" class="flex-1 bg-blue-600 hover:bg-blue-500 disabled:opacity-40 disabled:cursor-not-allowed py-3 rounded-lg font-bold">Pay</button>
      </div>
    </div>
    <div id="payDone" class="hidden text-center py-4">
      <div class="w-14 h-14 mx-auto rounded-full bg-emerald-500/20 text-emerald-300 flex items-center justify-center text-3xl">✓</div>
      <h2 class="text-xl font-bold mt-3">Payment complete</h2>
      <p id="payDoneMsg" class="text-slate-300 text-sm mt-1"></p>
      <p id="payDoneBal" class="font-bold mt-2"></p>
      <div id="payLinks" class="mt-4 space-y-2"></div>
      <p class="text-xs text-slate-400 mt-3">It now appears in your transaction history.</p>
      <button onclick="closePay()" class="w-full mt-5 bg-blue-600 hover:bg-blue-500 py-3 rounded-lg font-bold">Done</button>
    </div>
  </div>
</div>

<div id="toast" class="fixed bottom-6 left-1/2 -translate-x-1/2 bg-slate-800 border border-blue-400/40 px-5 py-3 rounded-full font-semibold shadow-xl hidden z-50"></div>

<script>
const CSRF = <?php echo json_encode($_SESSION['csrf'] ?? ''); ?>;
const LOGOS = <?php echo json_encode($logos); ?>;
const PAID = <?php echo json_encode($paid); ?>;
const $ = id => document.getElementById(id);
const peso = n => '₱' + Number(n).toLocaleString('en-PH', {minimumFractionDigits: 2, maximumFractionDigits: 2});
const esc = s => String(s).replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
const setHTML = (id, h) => { const e = $(id); if (e._h !== h) { e.innerHTML = h; e._h = h; } };   // only redraw when data changed
const fmtDate = d => new Date(d.replace(' ', 'T')).toLocaleDateString('en-PH', {month: 'short', day: '2-digit', year: 'numeric'});
function toast(m) { const t = $('toast'); t.textContent = m; t.classList.remove('hidden'); clearTimeout(t._t); t._t = setTimeout(() => t.classList.add('hidden'), 2800); }

async function call(url, data) {
  let r;
  try { r = await fetch(url, data ? {method: 'POST', body: new URLSearchParams({...data, csrf: CSRF})} : {cache: 'no-store'}); }
  catch (e) { return {success: false, message: 'Cannot reach the server. Try again.'}; }
  try { return await r.json(); }
  catch (e) { return {success: false, message: 'Something went wrong on the server. Please try again.'}; }
}

const appLink = s => s.app_url ? esc(s.app_url) : s.provider ? 'demo_app.php?app=' + encodeURIComponent(s.provider) : 'demo_app.php?bill=' + (+s.sub_id);   // demo partner app unless a real link was set
const logoOf = s => (s.provider && LOGOS[s.provider]) || `<div class="w-9 h-9 shrink-0 rounded-full ${avatar(s.name)} flex items-center justify-center font-bold text-sm">${esc((s.name[0] || '?').toUpperCase())}</div>`;

/* ---------- navigation ---------- */
const NAV = [
  ['home','Home','<path d="M3 11l9-8 9 8v9a1 1 0 0 1-1 1h-5v-6H9v6H4a1 1 0 0 1-1-1z"/>'],
  ['accounts','Accounts','<circle cx="12" cy="8" r="4"/><path d="M4 21c0-4 4-6 8-6s8 2 8 6"/>',1],
  ['transfer','Transfer','<path d="M4 12h16M14 6l6 6-6 6"/>'],
  ['bills','Bills Payment','<path d="M6 3h12v18l-3-2-3 2-3-2-3 2z"/><path d="M9 8h6M9 12h6"/>'],
  ['cards','Cards','<rect x="2" y="5" width="20" height="14" rx="2"/><path d="M2 10h20"/>',1],
  ['loans','Loans','<path d="M12 2v20M17 6H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/>',1],
  ['investments','Investments','<path d="M3 17l6-6 4 4 8-8M15 7h6v6"/>',1],
  ['rewards','Rewards','<path d="M12 3l2.9 5.9 6.5.9-4.7 4.6 1.1 6.5L12 17.8 6.2 20.9l1.1-6.5L2.6 9.8l6.5-.9z"/>',1],
  ['history','Transaction History','<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>'],
  ['settings','Settings','<circle cx="12" cy="12" r="3"/><path d="M12 2v3M12 19v3M2 12h3M19 12h3M5 5l2 2M17 17l2 2M19 5l-2 2M7 17l-2 2"/>'],
  ['logout','Log out','<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4M16 17l5-5-5-5M21 12H9"/>']
];
const VIEWS = ['home','transfer','history','settings'];
const navHTML = mob => NAV.filter(n => !mob || !n[3]).map(([k, l, ic, soon]) =>
  `<button class="nav-btn ${mob ? 'mob' : ''}" data-v="${k}" onclick="${soon ? `toast('${l} is coming soon.')` : k === 'logout' ? 'logout()' : k === 'bills' ? 'openBills()' : `show('${k}')`}"><svg viewBox="0 0 24 24">${ic}</svg><span>${l}</span></button>`).join('');
$('sideNav').innerHTML = navHTML(false); $('mobNav').innerHTML = navHTML(true);

function show(v) { if (location.hash.slice(1) === v) apply(v); else location.hash = v; }
function apply(v) {
  if (!VIEWS.includes(v)) v = 'home';
  document.querySelectorAll('.view').forEach(e => e.classList.toggle('hidden', e.id !== 'v-' + v));
  document.querySelectorAll('[data-v]').forEach(b => b.classList.toggle('active', b.dataset.v === v));
  scrollTo(0, 0);
  if (v === 'settings') loadProfile();
  if (v === 'history') { renderTabs(); if (hTab === 'sum') loadReport(); if (hTab === 'act') loadActivity(); }
}
addEventListener('hashchange', () => apply(location.hash.slice(1)));

/* ---------- data ---------- */
let S = {balance: 0, name: '', accno: '', history: [], pending: [], subs: []}, eyeHidden = false, filter = 'all', q = '';

async function refresh() {
  const [b, h, p, s] = await Promise.all([call('api/balance.php'), call('api/history.php'), call('api/pending.php'), call('api/subscriptions.php')]);
  if (!b.success && b.message === 'Please log in.') { location = 'index.php'; return; }
  if (b.success) { S.balance = b.balance; S.name = b.name; S.accno = b.account_number; S.needsPin = !!b.needs_pin; S.status = b.status; }
  if (h.success) S.history = h.transactions;
  if (p.success) S.pending = p.pending;
  if (s.success) S.subs = s.subscriptions;
  renderAll();
  afterLoad();
}

function renderAll() {
  const parts = S.name.split(' '), first = parts[0] || '';
  $('welcome').textContent = 'Welcome Back, ' + first;
  $('avatar').textContent = (first[0] || '?').toUpperCase();
  $('chipAcc').textContent = '****** ' + S.accno.slice(-4);
  $('chipName').textContent = first + (parts.length > 1 ? ' ' + parts[parts.length - 1][0] + '.' : '');
  $('balance').textContent = eyeHidden ? '₱ ••••••' : peso(S.balance);
  $('accno').textContent = S.accno;
  $('bellDot').classList.toggle('hidden', !S.pending.length);
  $('frozenStrip').classList.toggle('hidden', S.status !== 'frozen');
  const ps = $('pendingStrip');
  ps.classList.toggle('hidden', !S.pending.length);
  ps.textContent = S.pending.length + (S.pending.length === 1 ? ' transfer is' : ' transfers are') + ' waiting for you. Tap to review.';
  renderUpcoming(); renderTx(); renderPending(); renderBills();
}
function toggleEye() { eyeHidden = !eyeHidden; renderAll(); }

/* ---------- transactions ---------- */
const mmss = s => Math.floor(s / 60) + ':' + String(s % 60).padStart(2, '0');
const undoBtn = t => {
  if (t.direction !== 'sent' || t.kind !== 'transfer') return '';
  const cls = 'text-xs font-bold bg-white/10 hover:bg-white/20 rounded-full px-3 py-1.5 whitespace-nowrap no-print';
  if (t.status === 'pending') return `<button onclick="undoTx(${+t.id})" class="${cls}">Cancel</button>`;
  if (t.status === 'completed' && +t.undo_secs > 0) return `<button onclick="undoTx(${+t.id})" class="${cls}">Undo ${mmss(+t.undo_secs)}</button>`;
  return '';
};
async function undoTx(id) {
  if (!confirm('Undo this transfer? The money goes back to your account.')) return;
  const r = await call('api/undo.php', {transaction_id: id});
  toast(r.message); refresh();
}
const txRow = t => {
  const sent = t.direction === 'sent', done = t.status === 'completed';
  const tag = done ? '' : ` <span class="ml-1 px-2 py-0.5 rounded-full ${t.status === 'pending' ? 'bg-amber-500/20 text-amber-300' : 'bg-white/10 text-slate-300'}">${esc(t.status === 'reversed' ? 'undone' : t.status)}</span>`;
  const color = !done ? 'text-slate-400' : sent ? 'text-red-400' : 'text-emerald-400';
  return `<li class="flex items-center gap-4 py-4 border-b border-white/20 text-sm">
    <span class="w-9 h-9 shrink-0 rounded-full flex items-center justify-center font-bold ${sent ? 'bg-rose-100 text-rose-600' : 'bg-emerald-100 text-emerald-600'}">${sent ? '↑' : '↓'}</span>
    <span class="w-28 text-xs text-slate-300 hidden sm:block">${esc(fmtDate(t.created_at))}</span>
    <span class="flex-1 min-w-0"><span class="font-semibold block truncate">${esc(t.other_name)}</span><span class="text-xs text-slate-300">${t.kind === 'bill' ? 'Bill payment' : sent ? 'Sent' : 'Received'}${tag}${!sent && done && +t.undo_secs > 0 ? ` <span class="text-amber-300">&middot; the sender can still undo (${mmss(+t.undo_secs)})</span>` : ''}</span></span>
    <span class="font-bold whitespace-nowrap ${color}">${sent ? '-' : '+'} ${peso(t.amount)}</span>${undoBtn(t)}</li>`;
};
const empty = m => `<li class="py-6 text-slate-300 text-sm">${m}</li>`;
function renderTx() {
  setHTML('recent', S.history.length ? S.history.slice(0, 4).map(txRow).join('') : empty('No transactions yet. Send your first transfer.'));
  const list = S.history.filter(t => (filter === 'all' || t.direction === filter) && (!q || (t.other_name + ' ' + t.status + ' ' + t.direction).toLowerCase().includes(q)));
  setHTML('history', list.length ? list.map(txRow).join('') : empty('No matching transactions.'));
  setHTML('filters', ['all', 'sent', 'received'].map(f => `<button onclick="setFilter('${f}')" class="px-4 py-2 rounded-full capitalize ${filter === f ? 'bg-blue-600' : 'bg-white/10'}">${f}</button>`).join(''));
}
function setFilter(f) { filter = f; renderTx(); }
$('search').addEventListener('input', e => { q = e.target.value.trim().toLowerCase(); if (location.hash.slice(1) !== 'history') show('history'); if (hTab !== 'tx') setTab('tx'); renderTx(); });

/* ---------- upcoming payments / bills (CRUD) ---------- */
function daysLeft(d) {
  const t = new Date(); t.setHours(0, 0, 0, 0);
  const n = Math.round((new Date(d + 'T00:00:00') - t) / 86400000);
  return n < 0 ? 'Overdue by ' + (-n) + (n === -1 ? ' day' : ' days') : n === 0 ? 'Due today' : n + (n === 1 ? ' day left' : ' days left');
}
const menu = s => `<details class="relative"><summary class="cursor-pointer px-1 font-black select-none" aria-label="Options">⋮</summary>
  <div class="absolute right-0 z-20 mt-1 w-32 bg-slate-900 text-white rounded-lg shadow-xl text-sm overflow-hidden border border-white/10">
    <a href="${appLink(s)}" target="_blank" rel="noopener noreferrer" class="block w-full text-left px-3 py-2 hover:bg-slate-800">Open app ↗</a>
    <button onclick="startPay([${+s.sub_id}])" class="block w-full text-left px-3 py-2 hover:bg-slate-800">Pay now</button>
    <button onclick="openSub(${+s.sub_id})" class="block w-full text-left px-3 py-2 hover:bg-slate-800">Edit</button>
    <button onclick="deleteSub(${+s.sub_id})" class="block w-full text-left px-3 py-2 hover:bg-slate-800 text-red-300">Delete</button>
  </div></details>`;

function renderUpcoming() {
  const open = S.subs.filter(s => s.status !== 'paid').slice(0, 2);
  setHTML('upcoming', open.length ? open.map((s, i) => `<div class="rounded-2xl p-4 shadow-xl ${i % 2 ? 'bg-gradient-to-br from-sky-400 to-blue-600 text-white' : 'bg-white text-slate-900'}">
      <div class="flex justify-between items-start">${logoOf(s)}${menu(s)}</div>
      <p class="font-bold text-lg mt-3 truncate">${esc(s.name)}</p>
      <p class="font-semibold">${peso(s.price)}${s.frequency === 'monthly' ? '<span class="text-xs font-medium opacity-70">/month</span>' : ''}</p>
      <p class="text-xs font-semibold mt-3">${esc(daysLeft(s.due_date))}</p></div>`).join('')
    : `<button onclick="openLink()" class="col-span-2 rounded-2xl border border-dashed border-white/40 p-5 text-sm text-slate-200 text-left">No upcoming payments. <b>Link an app</b></button>`);
}

/* ---------- reports, activity log, settings ---------- */
let hTab = 'tx'; const charts = {};
const fmtDT = d => new Date(d.replace(' ', 'T')).toLocaleString('en-PH', {month: 'short', day: '2-digit', hour: 'numeric', minute: '2-digit'});
const LABELS = {login:'Signed in', login_failed:'Failed sign-in', logout:'Signed out', register:'Account created', guest_created:'Demo account created',
  transfer_sent:'Transfer sent', transfer_accepted:'Transfer accepted', transfer_declined:'Transfer declined', transfer_cancelled:'Transfer cancelled', transfer_undone:'Transfer undone', transfer_reversed:'Transfer reversed', bills_paid:'Bills paid', checkout_paid:'App payment',
  bill_created:'Bill added', bill_updated:'Bill updated', bill_deleted:'Bill deleted', pin_created:'PIN created', pin_changed:'PIN changed', pin_failed:'Wrong PIN',
  pin_locked:'PIN locked', password_changed:'Password changed', profile_updated:'Profile updated', account_frozen:'Account frozen', account_unfrozen:'Account unfrozen', export:'Data downloaded'};
function renderTabs() {
  $('hTabs').innerHTML = [['tx','Transactions'], ['sum','Summary & charts'], ['act','Activity log']].map(([k, l]) =>
    `<button onclick="setTab('${k}')" class="px-4 py-2 rounded-full ${hTab === k ? 'bg-blue-600' : 'bg-white/10'}">${l}</button>`).join('');
  ['tx', 'sum', 'act'].forEach(k => $('tab-' + k).classList.toggle('hidden', k !== hTab));
}
function setTab(k) { hTab = k; renderTabs(); if (k === 'sum') loadReport(); if (k === 'act') loadActivity(); }
function upsertChart(id, type, data) {
  if (charts[id]) { charts[id].data = data; charts[id].update(); return; }
  charts[id] = new Chart($(id), {type, data, options: {responsive: true, plugins: {legend: {display: type === 'bar'}}}});
}
async function loadReport() {
  const r = await call('api/report.php'); if (!r.success) return;
  const s = r.summary, card = (t, v, c) => `<div class="glass p-4"><p class="text-xs text-slate-300">${t}</p><p class="text-lg font-extrabold mt-1 ${c || ''}">${v}</p></div>`;
  setHTML('sumCards', card('Money sent', peso(s.sent), 'text-red-300') + card('Money received', peso(s.received), 'text-emerald-300') + card('Bills paid', peso(s.bills)) + card('Transactions', s.completed + ' done, ' + s.pending + ' pending'));
  setHTML('topRec', r.recipients.length ? r.recipients.map(x => `<li class="flex justify-between py-2 border-b border-white/10 text-sm"><span>${esc(x.name)} <span class="text-xs text-slate-400">(${+x.n}x)</span></span><b>${peso(x.total)}</b></li>`).join('') : empty('No transfers sent yet.'));
  setHTML('catList', r.categories.length ? r.categories.map(x => `<li class="flex justify-between py-2 border-b border-white/10 text-sm"><span>${esc(x.category)} <span class="text-xs text-slate-400">(${+x.n}x)</span></span><b>${peso(x.total)}</b></li>`).join('') : empty('No bills paid yet.'));
  if (typeof Chart === 'undefined') { $('chartNote').classList.remove('hidden'); return; }
  $('chartNote').classList.add('hidden');
  Chart.defaults.color = '#cbd5e1'; Chart.defaults.borderColor = 'rgba(255,255,255,.12)';
  upsertChart('chMonthly', 'bar', {labels: r.monthly.map(m => m.label), datasets: [
    {label: 'Received', data: r.monthly.map(m => m.received), backgroundColor: '#34d399'},
    {label: 'Sent', data: r.monthly.map(m => m.sent), backgroundColor: '#f87171'},
    {label: 'Bills', data: r.monthly.map(m => m.bills), backgroundColor: '#60a5fa'}]});
  upsertChart('chBalance', 'line', {labels: r.balance_series.map(p => p.label), datasets: [
    {label: 'Balance', data: r.balance_series.map(p => p.balance), borderColor: '#38bdf8', backgroundColor: 'rgba(56,189,248,.15)', fill: true, tension: .25}]});
}
async function loadActivity() {
  const r = await call('api/activity.php'); if (!r.success) return;
  setHTML('actList', r.activity.length ? r.activity.map(a => `<li class="py-3 border-b border-white/15 text-sm flex justify-between gap-3">
    <span><b>${esc(LABELS[a.action] || a.action)}</b>${a.detail ? `<span class="text-slate-300"> &middot; ${esc(a.detail)}</span>` : ''}</span>
    <span class="text-xs text-slate-400 whitespace-nowrap">${esc(fmtDT(a.created_at))}</span></li>`).join('') : empty('No activity yet.'));
}
setInterval(() => { if (location.hash.slice(1) === 'history' && hTab === 'sum') loadReport(); }, 15000);

const note = (id, t, ok) => { const e = $(id); e.textContent = t; e.className = 'text-sm min-h-[1.25rem] ' + (ok ? 'text-emerald-300' : 'text-red-300'); };
async function loadProfile() {
  const r = await call('api/profile.php'); if (!r.success) return;
  const p = r.profile;
  $('pfUser').textContent = p.guest ? 'Demo guest account' : p.username; $('pfSince').textContent = fmtDate(p.since);
  $('pfName').value = p.name; $('pfEmail').value = p.email; $('pfContact').value = p.contact;
  renderFreeze();
}
function renderFreeze() {
  const f = S.status === 'frozen';
  $('fzText').textContent = f ? 'Your account is frozen. No money can be sent or paid until you unfreeze it.' : 'Freeze your account to block every transfer and payment instantly. Unfreezing needs your PIN.';
  $('fzPin').classList.toggle('hidden', !f); $('fzBtn').textContent = f ? 'Unfreeze account' : 'Freeze my account';
}
async function saveProfile() {
  const name = $('pfName').value.trim(), email = $('pfEmail').value.trim(), contact = $('pfContact').value.trim();
  if (!name) return note('pfMsg', 'Enter your name.', false);
  if (!/^[^@\s]+@[^@\s]+\.[^@\s]+$/.test(email)) return note('pfMsg', 'Enter a valid email address.', false);
  if (!/^[0-9+\- ]{7,15}$/.test(contact)) return note('pfMsg', 'Enter a valid contact number.', false);
  const r = await call('api/profile.php', {action: 'update_profile', name, email, contact_NO: contact});
  note('pfMsg', r.message, r.success); if (r.success) refresh();
}
async function changePassword() {
  if ($('pwNew').value.length < 8) return note('pwMsg', 'The new password must be at least 8 characters.', false);
  if ($('pwNew').value !== $('pwNew2').value) return note('pwMsg', 'The new passwords do not match.', false);
  const r = await call('api/profile.php', {action: 'change_password', current_password: $('pwCur').value, new_password: $('pwNew').value, confirm_password: $('pwNew2').value});
  note('pwMsg', r.message, r.success); if (r.success) ['pwCur', 'pwNew', 'pwNew2'].forEach(i => $(i).value = '');
}
async function changePin() {
  if (!/^\d{4}$/.test($('pnNew').value)) return note('pnMsg', 'The new PIN must be exactly 4 digits.', false);
  if ($('pnNew').value !== $('pnNew2').value) return note('pnMsg', 'The new PINs do not match.', false);
  const r = await call('api/profile.php', {action: 'change_pin', current_pin: $('pnCur').value, new_pin: $('pnNew').value, confirm_pin: $('pnNew2').value});
  note('pnMsg', r.message, r.success); ['pnCur', 'pnNew', 'pnNew2'].forEach(i => $(i).value = '');
}
async function toggleFreeze() {
  const f = S.status === 'frozen';
  const r = await call('api/profile.php', f ? {action: 'unfreeze', pin: $('fzPin').value} : {action: 'freeze'});
  note('fzMsg', r.message, r.success); $('fzPin').value = '';
  if (r.success) { await refresh(); renderFreeze(); }
}

/* ---------- link an app / receipt / PIN setup ---------- */
function openLink() { $('linkModal').classList.replace('hidden', 'flex'); }
function closeLink() { $('linkModal').classList.replace('flex', 'hidden'); }
function closePaid() { $('paidModal').classList.replace('flex', 'hidden'); }
let paidShown = false;
function afterLoad() {
  if (S.needsPin) { $('pinSetupModal').classList.replace('hidden', 'flex'); return; }
  if (PAID && !paidShown) {
    paidShown = true;
    $('paidLogo').innerHTML = PAID.logo; $('paidMerchant').textContent = PAID.merchant; $('paidPlan').textContent = PAID.plan_name;
    $('paidAmount').textContent = peso(PAID.amount); $('paidRef').textContent = PAID.reference; $('paidBal').textContent = peso(S.balance);
    $('paidBack').href = 'demo_app.php?app=' + encodeURIComponent(PAID.provider);
    $('paidModal').classList.replace('hidden', 'flex');
    history.replaceState(null, '', 'dashboard.php');
  }
}
async function savePin() {
  const r = await call('api/set_pin.php', {pin: $('spPin').value, confirm_pin: $('spPin2').value});
  if (!r.success) { $('spMsg').textContent = r.message; return; }
  $('pinSetupModal').classList.replace('flex', 'hidden'); S.needsPin = false; toast(r.message); refresh();
}

/* ---------- Upcoming Payments modal ---------- */
const sel = new Set();
let calOn = false, calMonth = new Date(); calMonth.setDate(1);
const AV = ['bg-indigo-700','bg-blue-600','bg-sky-600','bg-violet-600','bg-teal-600','bg-cyan-700'];
const avatar = n => AV[[...n].reduce((a, c) => a + c.charCodeAt(0), 0) % AV.length];
const dayDiff = d => { const t = new Date(); t.setHours(0, 0, 0, 0); return Math.round((new Date(d + 'T00:00:00') - t) / 86400000); };
const badge = s => {
  if (s.status === 'paid') return ['Paid', 'bg-emerald-500/25 text-emerald-200'];
  const n = dayDiff(s.due_date);
  return [daysLeft(s.due_date), n < 0 ? 'bg-red-500/30 text-red-200' : n <= 3 ? 'bg-amber-500/30 text-amber-200' : 'bg-white/15 text-slate-100'];
};
const subLine = s => peso(s.price) + (s.frequency === 'monthly' ? '/month' : '') + (s.category ? ' • ' + esc(s.category) : '');
const rowMenu = s => `<details class="relative"><summary class="cursor-pointer px-1.5 font-black select-none" aria-label="Options">⋮</summary>
  <div class="absolute right-0 z-30 mt-1 w-32 bg-slate-900 rounded-lg shadow-xl text-sm overflow-hidden border border-white/10">
    <a href="${appLink(s)}" target="_blank" rel="noopener noreferrer" class="block w-full text-left px-3 py-2 hover:bg-slate-800">Open app ↗</a>
    <button onclick="openSub(${+s.sub_id})" class="block w-full text-left px-3 py-2 hover:bg-slate-800">Edit</button>
    <button onclick="deleteSub(${+s.sub_id})" class="block w-full text-left px-3 py-2 hover:bg-slate-800 text-red-300">Delete</button>
  </div></details>`;

const billRow = s => {
  const paid = s.status === 'paid', [txt, cls] = badge(s), id = +s.sub_id;
  return `<div class="flex items-center gap-3 rounded-xl bg-white/10 border border-white/10 px-3 py-3 ${paid ? 'opacity-60' : ''}">
    <input type="checkbox" class="w-4 h-4 accent-blue-500 shrink-0" ${paid ? 'disabled' : ''} ${sel.has(id) ? 'checked' : ''} onchange="toggleSel(${id}, this.checked)" aria-label="Select ${esc(s.name)}">
    ${logoOf(s)}
    <div class="flex-1 min-w-0"><p class="font-semibold text-sm truncate">${esc(s.name)}</p><p class="text-xs text-slate-300 truncate">${subLine(s)}</p></div>
    <span class="text-[11px] font-semibold px-2.5 py-1 rounded-full whitespace-nowrap ${cls}">${esc(txt)}</span>
    ${paid ? '' : `<button onclick="startPay([${id}])" class="text-xs bg-blue-600 hover:bg-blue-500 px-3 py-1.5 rounded-lg font-bold">Pay</button>`}
    ${rowMenu(s)}</div>`;
};

function calHTML(open) {
  const y = calMonth.getFullYear(), m = calMonth.getMonth(), first = new Date(y, m, 1).getDay(), days = new Date(y, m + 1, 0).getDate(), by = {};
  open.forEach(s => { const [Y, M, D] = s.due_date.split('-').map(Number); if (Y === y && M === m + 1) (by[D] = by[D] || []).push(s); });
  let cells = '';
  for (let i = 0; i < first; i++) cells += '<span></span>';
  for (let d = 1; d <= days; d++) cells += `<span class="aspect-square flex items-center justify-center rounded-lg text-xs ${by[d] ? 'bg-blue-600 font-bold' : 'bg-white/5 text-slate-300'}" title="${by[d] ? esc(by[d].map(s => s.name).join(', ')) : ''}">${d}</span>`;
  const list = Object.keys(by).map(Number).sort((a, b) => a - b).flatMap(d => by[d]).map(s =>
    `<div class="flex justify-between text-sm py-1.5 border-b border-white/10"><span>${esc(fmtDate(s.due_date + ' 00:00:00'))} · ${esc(s.name)}</span><b>${peso(s.price)}</b></div>`).join('');
  return `<div class="flex items-center justify-between mb-3"><button onclick="calNav(-1)" class="px-3 py-1 rounded-lg bg-white/10" aria-label="Previous month">‹</button><b>${calMonth.toLocaleDateString('en-PH', {month: 'long', year: 'numeric'})}</b><button onclick="calNav(1)" class="px-3 py-1 rounded-lg bg-white/10" aria-label="Next month">›</button></div>
    <div class="grid grid-cols-7 gap-1.5 text-center text-[11px] text-slate-400 mb-1">${['S','M','T','W','T','F','S'].map(d => `<span>${d}</span>`).join('')}</div>
    <div class="grid grid-cols-7 gap-1.5">${cells}</div>
    <div class="mt-3">${list || '<p class="text-sm text-slate-300 text-center py-2">No bills due this month.</p>'}</div>`;
}
function calNav(n) { calMonth.setMonth(calMonth.getMonth() + n); renderBills(); }
function toggleCal() { calOn = !calOn; renderBills(); }

function renderBills() {
  const open = S.subs.filter(s => s.status !== 'paid');
  for (const id of [...sel]) if (!open.some(s => +s.sub_id === id)) sel.delete(id);
  const total = open.reduce((a, s) => a + +s.price, 0), picked = open.filter(s => sel.has(+s.sub_id)).reduce((a, s) => a + +s.price, 0);
  $('billsSummary').textContent = open.length ? open.length + (open.length === 1 ? ' bill' : ' bills') + ' due · ' + peso(total) : 'Nothing due';
  $('selAll').checked = open.length > 0 && sel.size === open.length;
  $('selAll').disabled = !open.length;
  $('payBar').classList.toggle('hidden', !sel.size);
  $('payBarText').textContent = sel.size + ' selected · ' + peso(picked);
  $('calBtn').textContent = calOn ? 'View List' : 'View Calendar';
  setHTML('billsBody', calOn ? calHTML(open) : S.subs.length ? S.subs.map(billRow).join('') : '<p class="text-sm text-slate-300 py-8 text-center">No payments yet. Tap + Add to create one.</p>');
}
function toggleSel(id, on) { on ? sel.add(+id) : sel.delete(+id); renderBills(); }
function selectAll(on) { sel.clear(); if (on) S.subs.filter(s => s.status !== 'paid').forEach(s => sel.add(+s.sub_id)); renderBills(); }
function openBills() { $('billsModal').classList.replace('hidden', 'flex'); renderBills(); }
function closeBills() { $('billsModal').classList.replace('flex', 'hidden'); }

/* ---- pay flow: review -> PIN -> receipt ---- */
let payIds = [], payBills = [];
function startPay(ids) {
  const bills = ids.map(id => S.subs.find(s => +s.sub_id === +id && s.status !== 'paid')).filter(Boolean);
  if (!bills.length) { toast('Select at least one bill.'); return; }
  payIds = bills.map(b => +b.sub_id); payBills = bills;
  const total = bills.reduce((a, b) => a + +b.price, 0), after = +S.balance - total, short = after < 0;
  $('payList').innerHTML = bills.map(b => `<li class="py-2 flex justify-between gap-3"><span class="truncate">${esc(b.name)}</span><b>${peso(b.price)}</b></li>`).join('');
  $('payTotal').textContent = peso(total); $('payBal').textContent = peso(S.balance);
  $('payAfter').textContent = peso(after); $('payAfter').className = 'font-bold ' + (short ? 'text-red-400' : '');
  $('payWarn').classList.toggle('hidden', !short);
  $('payBtn').disabled = short; $('payBtn').textContent = 'Pay ' + peso(total);
  $('payPin').value = ''; $('payMsg').textContent = '';
  $('payReview').classList.remove('hidden'); $('payDone').classList.add('hidden');
  $('payModal').classList.replace('hidden', 'flex'); $('payPin').focus();
}
function closePay() { $('payModal').classList.replace('flex', 'hidden'); }
async function confirmPay() {
  $('payBtn').disabled = true;
  const r = await call('api/pay_bills.php', {ids: payIds.join(','), pin: $('payPin').value});
  if (!r.success) { $('payMsg').textContent = r.message; $('payPin').value = ''; $('payBtn').disabled = false; return; }
  sel.clear(); $('payDoneMsg').textContent = r.message; $('payDoneBal').textContent = 'New balance: ' + peso(r.new_balance);
  $('payLinks').innerHTML = payBills.map(b => `<a href="${appLink(b)}" target="_blank" rel="noopener noreferrer" class="block bg-white/10 hover:bg-white/20 rounded-lg py-2 text-sm font-semibold">See it in the ${esc(b.name)} app ↗</a>`).join('');
  $('payReview').classList.add('hidden'); $('payDone').classList.remove('hidden');
  refresh();
}
addEventListener('keydown', e => {
  if (e.key !== 'Escape') return;
  for (const [m, close] of [['payModal', closePay], ['subModal', closeSub], ['pinModal', closePin], ['linkModal', closeLink], ['paidModal', closePaid], ['billsModal', closeBills]])
    if (!$(m).classList.contains('hidden')) { close(); break; }
});

let editingId = 0;
function openSub(id) {
  const s = id ? S.subs.find(x => +x.sub_id === id) : null;
  editingId = s ? id : 0;
  $('subTitle').textContent = s ? 'Edit payment' : 'Add payment';
  $('subName').value = s ? s.name : ''; $('subPrice').value = s ? s.price : ''; $('subDue').value = s ? s.due_date : ''; $('subCat').value = s && s.category ? s.category : ''; $('subFreq').value = s ? s.frequency : 'monthly'; $('subUrl').value = s && s.app_url ? s.app_url : '';
  $('subMsg').textContent = '';
  $('subModal').classList.replace('hidden', 'flex');
}
function closeSub() { $('subModal').classList.replace('flex', 'hidden'); }
async function saveSub() {
  const name = $('subName').value.trim(), price = parseFloat($('subPrice').value), due = $('subDue').value;
  if (!name || name.length > 100) { $('subMsg').textContent = 'Enter a name (up to 100 characters).'; return; }
  if (!(price > 0)) { $('subMsg').textContent = 'Enter a price above 0.'; return; }
  if (!due) { $('subMsg').textContent = 'Choose a due date.'; return; }
  const data = {action: editingId ? 'update' : 'create', name, price, due_date: due, category: $('subCat').value.trim(), frequency: $('subFreq').value, app_url: $('subUrl').value.trim()};
  if (editingId) data.id = editingId;
  const r = await call('api/subscriptions.php', data);
  if (!r.success) { $('subMsg').textContent = r.message; return; }
  closeSub(); toast(r.message); refresh();
}
async function deleteSub(id) {
  if (!confirm('Delete this payment?')) return;
  const r = await call('api/subscriptions.php', {action: 'delete', id});
  toast(r.message); refresh();
}

/* ---------- transfers ---------- */
let receiver = null, receiverName = '';
function renderPending() {
  setHTML('pending', S.pending.length ? S.pending.map(t => `<li class="py-3 flex items-center justify-between gap-3">
    <div class="min-w-0"><p class="font-semibold text-sm">${esc(t.sender_name)} wants to send you ${peso(t.amount)}</p><p class="text-xs text-slate-300">${esc(fmtDate(t.created_at))}</p></div>
    <div class="flex gap-2 shrink-0">
      <button onclick="respond(${+t.id}, 'decline')" class="bg-white/10 hover:bg-white/20 px-3 py-2 rounded-lg text-sm font-semibold">Decline</button>
      <button onclick="respond(${+t.id}, 'accept')" class="bg-emerald-600 hover:bg-emerald-500 px-3 py-2 rounded-lg text-sm font-semibold">Accept</button>
    </div></li>`).join('') : empty('Nothing waiting for you.'));
}
async function respond(id, action) { const r = await call('api/respond.php', {transaction_id: id, action}); toast(r.message); refresh(); }

async function findReceiver() {
  const n = $('recvNo').value.trim();
  const r = await call('api/find_receiver.php', {account_number: n});
  receiver = r.success ? n : null; receiverName = r.success ? r.name : '';
  $('recvMsg').textContent = r.success ? 'Sending to ' + r.name : r.message;
  $('recvMsg').className = 'text-sm mt-2 min-h-[1.25rem] ' + (r.success ? 'text-emerald-400' : 'text-red-400');
  $('shield').classList.toggle('hidden', !(r.success && r.first_time));
  $('amount').disabled = $('sendBtn').disabled = !r.success;
}
function openPin() {
  const amt = parseFloat($('amount').value);
  if (!receiver || !(amt > 0)) { $('recvMsg').textContent = 'Enter an amount.'; $('recvMsg').className = 'text-sm mt-2 text-red-400'; return; }
  $('pinSummary').textContent = 'Send ' + peso(amt) + ' to ' + receiverName;
  $('pin').value = ''; $('pinMsg').textContent = '';
  $('pinModal').classList.replace('hidden', 'flex'); $('pin').focus();
}
function closePin() { $('pinModal').classList.replace('flex', 'hidden'); }
async function confirmTransfer() {
  const r = await call('api/transfer.php', {account_number: receiver, amount: $('amount').value, pin: $('pin').value});
  if (!r.success) { $('pinMsg').textContent = r.message; $('pin').value = ''; return; }
  closePin();
  receiver = null; $('recvNo').value = ''; $('amount').value = ''; $('recvMsg').textContent = '';
  $('shield').classList.add('hidden'); $('amount').disabled = $('sendBtn').disabled = true;
  toast(r.message); refresh();
}

async function logout() { await call('api/logout.php', {}); location = 'index.php'; }

apply(location.hash.slice(1));
refresh();
setInterval(refresh, 4000);
</script>
</body>
</html>
