<?php
require_once __DIR__ . '/api/session.php';
if (isset($_SESSION['user_id'])) { header('Location: dashboard.php'); exit; }
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Sign up - Ease Bank</title>
<link href="https://fonts.googleapis.com/css2?family=Montserrat:wght@400;600;700;900&family=Inter:wght@600&display=swap" rel="stylesheet">
<link rel="stylesheet" href="auth.css">
</head>
<body class="signup">
<div class="stage">
  <div class="bgfill"></div>
  <div class="circle"></div>
  <a href="index.php" class="back" aria-label="Back to home"><svg viewBox="0 0 24 24"><path d="M19 12H5M11 6l-6 6 6 6"/></svg></a>

  <h1 class="hero">New to <b>Ease</b> Bank?</h1>
  <p class="sub">Create your account and experience<br>easier banking.</p>
  <div class="tile" style="left:58px"><span data-ico="bolt"></span>Fast Cash</div>
  <div class="tile" style="left:290px"><span data-ico="shield"></span>Safe Bank</div>
  <div class="tile" style="left:521px"><span data-ico="card"></span>Fast Credit</div>
  <p class="have">Already Have an account? <a href="login.php">Login</a></p>
  <p class="copy">&copy; <?php echo date('Y'); ?> Ease Bank. All rights reserved.</p>

  <div class="card">
    <h1>Sign up</h1>

    <form id="f1" onsubmit="next(event)" novalidate>
      <div class="pill first"><span class="pi" data-ico="user"></span><i></i><input id="suUser" type="text" placeholder="Your username" autocomplete="username" maxlength="30"></div>
      <div class="pill"><span class="pi" data-ico="mail"></span><i></i><input id="suEmail" type="email" placeholder="Email" autocomplete="email"></div>
      <div class="pill"><span class="pi" data-ico="lock"></span><i></i><input id="suPass" type="password" placeholder="Password" autocomplete="new-password" oninput="checkMatch()">
        <button type="button" class="eye" onclick="togglePw('suPass', this)" aria-label="Show password"></button></div>
      <div class="pill"><span class="pi" data-ico="lock"></span><i></i><input id="suPass2" type="password" placeholder="Confirm Password" autocomplete="new-password" oninput="checkMatch()">
        <button type="button" class="eye" onclick="togglePw('suPass2', this)" aria-label="Show password"></button></div>
      <label class="chk c1"><input id="suTerms" type="checkbox"><span>I agree to the Terms and Conditions and Privacy Policy.</span></label>
      <label class="chk c2"><input id="suPromo" type="checkbox"><span>I would like to receive updates, promotions, and special offers from Ease Bank via email, SMS, or other communication channels.</span></label>
      <button type="submit" class="btn">Sign up</button>
      <p id="msg1" class="msg"></p>
    </form>

    <form id="f2" onsubmit="submitAll(event)" style="display:none" novalidate>
      <div class="pill first"><span class="pi" data-ico="user"></span><i></i><input id="suName" type="text" placeholder="Full name" maxlength="100" autocomplete="name"></div>
      <div class="pill"><span class="pi" data-ico="phone"></span><i></i><input id="suContact" type="tel" placeholder="Contact number" autocomplete="tel"></div>
      <div class="pill"><span class="pi" data-ico="lock"></span><i></i><input id="suPin" type="password" inputmode="numeric" maxlength="4" placeholder="4-digit PIN">
        <button type="button" class="eye" onclick="togglePw('suPin', this)" aria-label="Show PIN"></button></div>
      <div class="pill"><span class="pi" data-ico="lock"></span><i></i><input id="suPin2" type="password" inputmode="numeric" maxlength="4" placeholder="Confirm PIN">
        <button type="button" class="eye" onclick="togglePw('suPin2', this)" aria-label="Show PIN"></button></div>
      <p class="hint">Step 2 of 2. Your PIN confirms every payment, so keep it private.</p>
      <button type="submit" class="btn">Create account</button>
      <p id="msg2" class="msg"></p>
      <button type="button" class="backlink" onclick="back()">← Back</button>
    </form>
    <p class="mini">Already have an account? <a href="login.php">Login</a></p>
  </div>
</div>

<script src="auth.js"></script>
<script>
function checkMatch() {
  const bad = $('suPass2').value !== '' && $('suPass').value !== $('suPass2').value;
  say('msg1', bad ? 'Passwords do not match.' : '', false);
}
function next(e) {
  e.preventDefault();
  const u = $('suUser').value.trim(), em = $('suEmail').value.trim(), p = $('suPass').value;
  if (!/^[A-Za-z0-9_]{3,30}$/.test(u)) return say('msg1', 'Username: 3 to 30 letters, numbers or underscores.', false);
  if (!/^[^@\s]+@[^@\s]+\.[^@\s]+$/.test(em)) return say('msg1', 'Enter a valid email address.', false);
  if (p.length < 8) return say('msg1', 'Password must be at least 8 characters.', false);
  if (p !== $('suPass2').value) return say('msg1', 'Passwords do not match.', false);
  if (!$('suTerms').checked) return say('msg1', 'Please agree to the Terms and Conditions.', false);
  say('msg1', '', true);
  $('f1').style.display = 'none'; $('f2').style.display = 'block'; $('suName').focus();
}
function back() { $('f2').style.display = 'none'; $('f1').style.display = 'block'; }
async function submitAll(e) {
  e.preventDefault();
  if (!$('suName').value.trim()) return say('msg2', 'Enter your full name.', false);
  if (!/^[0-9+\- ]{7,15}$/.test($('suContact').value.trim())) return say('msg2', 'Enter a valid contact number.', false);
  if (!/^\d{4}$/.test($('suPin').value)) return say('msg2', 'PIN must be exactly 4 digits.', false);
  if ($('suPin').value !== $('suPin2').value) return say('msg2', 'PINs do not match.', false);
  const r = await api('api/register.php', {
    name: $('suName').value.trim(), username: $('suUser').value.trim(), email: $('suEmail').value.trim(),
    contact_NO: $('suContact').value.trim(), password: $('suPass').value, confirm_password: $('suPass2').value,
    pin: $('suPin').value, confirm_pin: $('suPin2').value, agree_terms: $('suTerms').checked ? '1' : '0'
  });
  if (r.success) { location = 'login.php?created=1'; return; }
  say('msg2', r.message, false);
}
</script>
</body>
</html>
