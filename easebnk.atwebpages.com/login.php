<?php
require_once __DIR__ . '/api/session.php';
require_once __DIR__ . '/demo_data.php';
if (isset($_SESSION['user_id'])) { header('Location: dashboard.php'); exit; }
$created = isset($_GET['created']);
$social = [];
foreach (SOCIAL as $k => $p) { $social[$k] = ['label' => $p['label'], 'accounts' => array_map(fn($a) => ['name' => $a[0], 'email' => $a[1]], $p['accounts'])]; }
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Log in - Ease Bank</title>
<script src="https://cdn.tailwindcss.com"></script>
<link href="https://fonts.googleapis.com/css2?family=Montserrat:wght@400;600;700;900&family=Inter:wght@600&display=swap" rel="stylesheet">
<link rel="stylesheet" href="auth.css">
</head>
<body class="login">
<div class="stage">
  <div class="circle"></div>
  <a href="index.php" class="back" aria-label="Back to home"><svg viewBox="0 0 24 24"><path d="M19 12H5M11 6l-6 6 6 6"/></svg></a>

  <div class="card">
    <h1>Log in</h1>
    <p class="welcome">Welcome Back!</p>
    <form onsubmit="doLogin(event)" novalidate>
      <div class="pill u"><span class="pi" data-ico="user"></span><i></i><input id="loginUser" type="text" placeholder="Your username" autocomplete="username"></div>
      <div class="pill p"><span class="pi" data-ico="lock"></span><i></i><input id="loginPass" type="password" placeholder="Password" autocomplete="current-password">
        <button type="button" class="eye" onclick="togglePw('loginPass', this)" aria-label="Show password"></button></div>
      <button type="button" class="forgot" onclick="say('loginMsg','Password reset is not part of this demo.',false)">Forgot Password?</button>
      <div class="divider"><i></i><span>OR CONTINUE WITH</span><i></i></div>
      <div class="social">
        <button type="button" class="sbtn" onclick="openSocial('google')"><span data-ico="google" style="display:flex"></span>Sign in with Google</button>
        <button type="button" class="sbtn" onclick="openSocial('apple')"><span data-ico="apple" style="display:flex"></span>Sign in with Apple</button>
      </div>
      <button type="submit" class="btn">Log in</button>
      <p id="loginMsg" class="msg" style="color:<?php echo $created ? '#86efac' : '#fecaca'; ?>"><?php echo $created ? 'Account created! Please log in.' : ''; ?></p>
    </form>
    <p class="bottom">Want to Create an Account? <a href="signup.php">Signup</a></p>
  </div>

  <h2 class="brand">Ease Bank</h2>
  <p class="tag">Everything you need, right at<br>your fingertips.</p>
  <div class="art">
    <svg viewBox="0 0 460 320" style="position:absolute;inset:0;width:100%;height:100%" aria-hidden="true">
      <defs><linearGradient id="wg" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#3b9dff"/><stop offset="1" stop-color="#0b3fb5"/></linearGradient>
      <linearGradient id="cg" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#8ccbff"/><stop offset="1" stop-color="#2f7cf0"/></linearGradient></defs>
      <ellipse cx="230" cy="185" rx="215" ry="62" fill="none" stroke="#38a3ff" stroke-width="6" transform="rotate(-14 230 185)" opacity=".85"/>
      <g transform="rotate(-6 240 120)"><rect x="150" y="45" width="230" height="140" rx="16" fill="#12388f"/></g>
      <g transform="rotate(-12 220 110)"><rect x="105" y="28" width="235" height="145" rx="16" fill="url(#cg)"/><text x="128" y="62" fill="#fff" font-size="17" font-weight="700" font-family="Montserrat,sans-serif">Ease Bank</text><rect x="128" y="86" width="34" height="24" rx="5" fill="#f4c95d"/></g>
      <rect x="85" y="112" width="295" height="172" rx="30" fill="url(#wg)"/><rect x="298" y="172" width="100" height="58" rx="28" fill="#0a3398"/><circle cx="332" cy="201" r="12" fill="#cfe6ff"/>
      <path d="M28 215 C 120 296, 360 296, 442 150" fill="none" stroke="#38a3ff" stroke-width="6" stroke-linecap="round"/>
    </svg>
    <img src="assets/wallet.png" alt="" onload="this.parentNode.querySelector('svg').style.display='none'" onerror="this.style.display='none'">
  </div>
  <p class="copy">&copy; <?php echo date('Y'); ?> Ease Bank. All rights reserved.</p>
</div>

<!-- Demo "Sign in with Google / Apple" chooser -->
<div id="socialModal" class="fixed inset-0 z-50 hidden items-center justify-center p-4" style="background:rgba(2,17,63,.7);backdrop-filter:blur(4px)">
  <div class="w-full max-w-md rounded-3xl p-7 border border-white/25 shadow-2xl" style="background:linear-gradient(160deg,rgba(40,115,235,.6),rgba(9,50,150,.92))">
    <div class="flex items-center justify-between"><h2 id="socialTitle" class="text-2xl font-bold"></h2>
      <button onclick="closeSocial()" class="w-9 h-9 rounded-full bg-white/20 hover:bg-white/30" aria-label="Close">✕</button></div>
    <p class="text-sm text-blue-100 mt-3">Choose an account to continue to Ease Bank.</p>
    <div id="socialList" class="mt-4 space-y-3"></div>
    <button onclick="say('socialMsg','Demo only: pick a sample account above, or sign up for an Ease Bank account.',false)" class="w-full mt-3 flex items-center gap-4 text-left rounded-2xl border border-white/25 bg-white/10 hover:bg-white/20 px-4 py-3">
      <span class="w-10 h-10 rounded-full bg-white/25 flex items-center justify-center text-lg">+</span>
      <span><span class="block font-semibold text-sm">Use another account</span><span id="socialOther" class="block text-xs text-blue-100"></span></span></button>
    <p id="socialMsg" class="text-sm mt-2 min-h-[1.25rem]"></p>
    <p class="text-[11px] text-blue-200 mt-2 leading-snug">To continue, <span id="socialName"></span> will share your name, email address, and profile picture with Ease Bank. <b>Demo sign-in: no real account is used.</b></p>
  </div>
</div>

<script src="auth.js"></script>
<script>
const SOCIAL = <?php echo json_encode($social); ?>;
async function doLogin(e) {
  e.preventDefault();
  if (!$('loginUser').value.trim() || !$('loginPass').value) { say('loginMsg', 'Please fill in all fields.', false); return; }
  const r = await api('api/login.php', {username: $('loginUser').value, password: $('loginPass').value});
  if (r.success) { location = 'dashboard.php'; return; }
  say('loginMsg', r.message, false);
}
function openSocial(p) {
  const s = SOCIAL[p];
  $('socialTitle').textContent = 'Sign in with ' + s.label;
  $('socialName').textContent = s.label;
  $('socialOther').textContent = 'Sign in with a different ' + s.label + ' account';
  $('socialMsg').textContent = '';
  $('socialList').innerHTML = Object.entries(s.accounts).map(([k, a]) => `<button onclick="socialLogin('${p}','${k}')" class="w-full flex items-center gap-4 text-left rounded-2xl border border-white/25 bg-white/10 hover:bg-white/20 px-4 py-3">
    <span class="w-10 h-10 rounded-full bg-blue-600 flex items-center justify-center font-bold">${a.name[0]}</span>
    <span><span class="block font-semibold text-sm">${a.name}</span><span class="block text-xs text-blue-100">${a.email}</span></span></button>`).join('');
  $('socialModal').classList.replace('hidden', 'flex');
}
function closeSocial() { $('socialModal').classList.replace('flex', 'hidden'); }
async function socialLogin(p, k) {
  const r = await api('api/social_login.php', {provider: p, account: k});
  if (r.success) { location = 'dashboard.php'; return; }
  say('socialMsg', r.message, false);
}
addEventListener('keydown', e => { if (e.key === 'Escape') closeSocial(); });
</script>
</body>
</html>
