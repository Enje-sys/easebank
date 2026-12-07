<?php
// Shared session setup. Every protected file loads this instead of calling session_start().
// - cookie hardening: HttpOnly, SameSite=Strict, Secure on https, strict session IDs
// - a session only works in the browser that logged in (a copied cookie is rejected elsewhere)
// - 15-minute idle timeout and 8-hour maximum
// - CSRF check for every POST except login / register / social login
// - responses are never cached
ini_set('display_errors', '0');
header('Cache-Control: no-store, max-age=0');
header('Pragma: no-cache');

if (session_status() === PHP_SESSION_NONE) {
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'secure' => $https, 'httponly' => true, 'samesite' => 'Strict']);
    session_start();
}

function end_session() {
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }
    if (session_status() === PHP_SESSION_ACTIVE) { session_destroy(); }
}

// Called right after a successful login
function start_login_session($userId, $accId) {
    if (session_status() !== PHP_SESSION_ACTIVE) { session_start(); }
    session_regenerate_id(true);
    $_SESSION = [];
    $_SESSION['user_id']     = (int)$userId;
    $_SESSION['acc_id']      = (int)$accId;
    $_SESSION['started']     = time();
    $_SESSION['last_active'] = time();
    $_SESSION['ua']          = hash('sha256', $_SERVER['HTTP_USER_AGENT'] ?? '');
    $_SESSION['csrf']        = bin2hex(random_bytes(32));
}

if (isset($_SESSION['user_id'])) {
    $uaNow   = hash('sha256', $_SERVER['HTTP_USER_AGENT'] ?? '');
    $expired = (time() - ($_SESSION['last_active'] ?? time()) > 900) || (time() - ($_SESSION['started'] ?? time()) > 28800);
    $foreign = isset($_SESSION['ua']) && !hash_equals($_SESSION['ua'], $uaNow);
    if ($expired || $foreign) {
        end_session();
    } else {
        $_SESSION['last_active'] = time();
        if (!isset($_SESSION['ua']))      { $_SESSION['ua'] = $uaNow; }
        if (!isset($_SESSION['started'])) { $_SESSION['started'] = time(); }
        if (empty($_SESSION['csrf']))     { $_SESSION['csrf'] = bin2hex(random_bytes(32)); }
    }
}

// CSRF: logged-in POST requests must carry the token the page was given
$publicPosts = ['login.php', 'register.php', 'social_login.php'];
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && isset($_SESSION['user_id']) && !in_array(basename($_SERVER['SCRIPT_NAME'] ?? ''), $publicPosts, true)) {
    $sent = $_POST['csrf'] ?? '';
    if (!is_string($sent) || !hash_equals($_SESSION['csrf'], $sent)) {
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'message' => 'Please refresh the page and try again.']);
        exit;
    }
}

require_once __DIR__ . '/helpers.php';
