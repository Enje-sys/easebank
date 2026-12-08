<?php
// Home page (Figma "HOME PAGE")
require_once __DIR__ . '/api/session.php';
if (isset($_SESSION['user_id'])) { header('Location: dashboard.php'); exit; }
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Ease Bank - Bank Made Simple For You</title>
<link href="https://fonts.googleapis.com/css2?family=Montserrat:wght@400;600;700;900&family=Inter:wght@600&display=swap" rel="stylesheet">
<link rel="stylesheet" href="auth.css">
<style>
/* ---------- entrance animation from Figma (plays once on load) ---------- */
@keyframes rise { from { opacity: 0; transform: translateY(100px); } to { opacity: 1; transform: none; } }
@keyframes fromLeft { from { transform: translate(-42px, 19px); } to { transform: none; } }
@keyframes drop { to { transform: translateY(35px); } }
@keyframes fromBelow { from { transform: translateY(52px); } to { transform: none; } }
@keyframes fromRight { from { transform: translate(35.57px, -31.39px); } to { transform: none; } }

.home .panel { position: absolute; left: 936px; top: -1200px; width: 3200px; height: 3480px;
  background: radial-gradient(ellipse 1100px 950px at 520px 1720px, #1159d4 0%, #0b47ae 38%, #063784 66%, #022a68 100%); }
.home .fade { position: absolute; left: 787px; top: -9px; width: 149px; height: 1089px; background: linear-gradient(to right, rgba(2,44,108,0), #00112c); }
.home .logo { position: absolute; left: 72px; top: 57px; margin: 0; font: 900 48px/58px Montserrat, sans-serif; white-space: nowrap; }
.home .logo b { color: #59aeff; font-weight: 900; }
.home .nl { position: absolute; top: 40px; height: 46px; display: flex; align-items: center; justify-content: center; font: 900 32px Montserrat, sans-serif; }
.home .pb { background: rgba(0,187,255,.2); border-radius: 30px; display: flex; align-items: center; justify-content: center; font: 900 32px Montserrat, sans-serif; }
.home .pb:hover { background: rgba(0,187,255,.34); }
.home .nl:hover { color: #9fd4ff; }
.home h1 { position: absolute; left: 72px; top: 357px; width: 855px; margin: 0; font: 900 84px/102px Montserrat, sans-serif; }
.home .lead { position: absolute; left: 79px; top: 570px; width: 723px; margin: 0; font: 400 24px/29.3px Montserrat, sans-serif; }
.home .art { position: absolute; left: 1028px; top: 211px; width: 864px; height: 615px; animation: rise 1s cubic-bezier(0,0,0,.991) .07s both; }
.home .art img { position: absolute; left: 0; top: -1.74%; width: 100%; height: 101.7%; }
.home .fb .c1, .home .fb .c2 { position: absolute; border-radius: 34px; border: 2px solid rgba(160,205,255,.6); }
.home .fb .c1 { left: 40px; top: 60px; width: 590px; height: 360px; transform: rotate(14deg); background: linear-gradient(135deg, #2f7cf0, #0a3fb0 70%); box-shadow: 0 20px 50px rgba(0,20,90,.5); }
.home .fb .c2 { left: 360px; top: 250px; width: 480px; height: 300px; transform: rotate(-10deg); background: linear-gradient(160deg, #1b4fb8, #0a2c7a); box-shadow: 0 20px 50px rgba(0,20,90,.5); }
.home .fb b { position: absolute; left: 50px; top: 38px; font: 700 40px Montserrat, sans-serif; letter-spacing: -1px; }
.home .sg { position: absolute; }
.home .sg svg { position: absolute; fill: #fff; filter: drop-shadow(0 0 8px rgba(255,255,255,.85)); }
.home .g2 { left: 1052px; top: 95px; width: 180px; height: 182px; animation: drop 1s cubic-bezier(0,-.086,0,.974) .07s both; }
.home .g4 { left: 1094px; top: 588px; width: 174px; height: 156px; animation: fromLeft 1.17s cubic-bezier(0,0,.009,1.009) .07s both; }
.home .g3 { left: 1241px; top: 811px; width: 588px; height: 134px; animation: fromBelow 1.17s cubic-bezier(0,0,0,1) .07s both; }
.home .g5 { left: 1632px; top: 193px; width: 274px; height: 246px; animation: fromRight 1.22s cubic-bezier(0,0,0,.966) .07s both; }
.home .copy { left: 56px; top: 1023px; }

@media (max-width: 899px) {
  body.home { overflow: auto; height: auto; }
  .home .stage { display: flex; flex-direction: column; align-items: stretch; justify-content: flex-start; padding: 18px 22px 36px; min-height: 100vh; }
  .home .panel, .home .fade, .home .sg { display: none; }
  .home .top { display: flex; align-items: center; justify-content: space-between; }
  .home .logo, .home .nl, .home .pb, .home h1, .home .lead, .home .art, .home .copy { position: static; }
  .home .logo { font-size: 30px; line-height: 36px; }
  .home .nav { display: flex; align-items: center; gap: 14px; }
  .home .nl, .home .pb { font-size: 16px; height: auto; width: auto !important; padding: 8px 16px; }
  .home h1 { margin-top: 56px; width: auto; font-size: 40px; line-height: 48px; }
  .home .lead { margin-top: 16px; width: auto; font-size: 17px; line-height: 24px; }
  .home .cta { align-self: flex-start; margin-top: 22px; padding: 12px 30px; font-size: 20px; }
  .home .art { width: 100%; height: auto; aspect-ratio: 864 / 615; margin-top: 28px; position: relative; }
  .home .copy { margin-top: 28px; font-size: 13px; }
}
</style>
</head>
<body class="home">
<svg width="0" height="0" style="position:absolute" aria-hidden="true"><symbol id="star" viewBox="0 0 24 24"><path d="M12 1.5l3 6.8 7.4.7-5.6 4.9 1.7 7.3L12 17.4 5.5 21.2l1.7-7.3L1.6 9l7.4-.7z"/></symbol></svg>
<div class="stage">
  <div class="panel"></div>
  <div class="fade"></div>

  <div class="top">
    <p class="logo"><b>Ease</b> Bank</p>
    <nav class="nav">
      <a class="nl" href="#faq" style="left:1345px;width:70px">FAQ</a>
      <a class="nl" href="#about" style="left:1508px;width:133px">About us</a>
      <a class="pb" href="login.php" style="position:absolute;left:1711px;top:31px;width:171px;height:64px">Log in</a>
    </nav>
  </div>

  <h1>BANK MADE SIMPLE FOR YOU</h1>
  <p class="lead">Experience banking with ease, where every transaction is simple, secure, and seamless.</p>
  <a class="pb cta" href="signup.php" style="position:absolute;left:74px;top:658px;width:208px;height:58px">Sign up</a>

  <div class="art">
    <div class="fb"><div class="c2"></div><div class="c1"><b>easebank</b></div></div>
    <img src="assets/home-cards.png" alt="" onload="this.parentNode.querySelector('.fb').style.display='none'" onerror="this.style.display='none'">
  </div>

  <div class="sg g2"><svg style="left:104px;top:9px;width:66px;height:66px"><use href="#star"/></svg><svg style="left:4px;top:103px;width:30px;height:30px"><use href="#star"/></svg><svg style="left:12px;top:154px;width:20px;height:20px"><use href="#star"/></svg></div>
  <div class="sg g5"><svg style="left:11px;top:10px;width:46px;height:46px"><use href="#star"/></svg><svg style="left:70px;top:38px;width:50px;height:50px"><use href="#star"/></svg><svg style="left:20px;top:71px;width:33px;height:33px"><use href="#star"/></svg><svg style="left:205px;top:179px;width:55px;height:55px"><use href="#star"/></svg></div>
  <div class="sg g4"><svg style="left:10px;top:11px;width:65px;height:65px"><use href="#star"/></svg><svg style="left:142px;top:50px;width:25px;height:25px"><use href="#star"/></svg><svg style="left:72px;top:108px;width:38px;height:38px"><use href="#star"/></svg></div>
  <div class="sg g3"><svg style="left:49px;top:46px;width:72px;height:72px"><use href="#star"/></svg><svg style="left:7px;top:39px;width:22px;height:22px"><use href="#star"/></svg><svg style="left:519px;top:9px;width:60px;height:60px"><use href="#star"/></svg></div>

  <p class="copy">&copy; <?php echo date('Y'); ?> Ease Bank. All rights reserved.</p>
</div>
<script src="auth.js"></script>
</body>
</html>
