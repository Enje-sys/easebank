<?php
// CRUD module: Upcoming Payments (table: subscriptions)
//   GET            -> READ   (list my payments)
//   POST create    -> CREATE
//   POST update    -> UPDATE (also used to mark paid/unpaid)
//   POST delete    -> DELETE
// Every query is limited to the logged-in user's account, so nobody can touch someone else's rows.
require_once __DIR__ . '/session.php';
header('Cache-Control: no-store');
header('Content-Type: application/json');
require_once __DIR__ . '/../db.php';

function fail($m) { echo json_encode(['success' => false, 'message' => $m]); exit; }

$accId = (int)($_SESSION['acc_id'] ?? 0);
if (!$accId) fail('Please log in.');

// ---------- READ ----------
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $stmt = $conn->prepare('SELECT sub_id, name, price, due_date, status, category, frequency, app_url, provider, plan FROM subscriptions WHERE acc_id = ? ORDER BY status ASC, due_date ASC');
    $stmt->bind_param('i', $accId);
    $stmt->execute();
    $rows = [];
    foreach ($stmt->get_result() as $r) $rows[] = $r;
    echo json_encode(['success' => true, 'subscriptions' => $rows]);
    exit;
}

$action = $_POST['action'] ?? '';
$id     = (int)($_POST['id'] ?? 0);

// ---------- DELETE ----------
if ($action === 'delete') {
    if ($id <= 0) fail('Payment not found.');
    $stmt = $conn->prepare('DELETE FROM subscriptions WHERE sub_id = ? AND acc_id = ?');
    $stmt->bind_param('ii', $id, $accId);
    $stmt->execute();
    if ($stmt->affected_rows === 0) fail('Payment not found.');
    log_activity($conn, $_SESSION['user_id'] ?? null, 'bill_deleted', 'Bill #' . $id);
    echo json_encode(['success' => true, 'message' => 'Payment deleted.']);
    exit;
}

if ($action !== 'create' && $action !== 'update') fail('Check the details and try again.');

// ---------- validation for create / update ----------
$name  = trim($_POST['name'] ?? '');
$price = round((float)($_POST['price'] ?? 0), 2);
$due   = $_POST['due_date'] ?? '';

if ($name === '' || mb_strlen($name) > 100)  fail('Enter a name (up to 100 characters).');
if ($price <= 0 || $price > 1000000)         fail('Enter a price above 0.');
$category  = trim($_POST['category'] ?? '');
$frequency = $_POST['frequency'] ?? 'monthly';
if (mb_strlen($category) > 40)                      fail('Category is too long.');
if (!in_array($frequency, ['once', 'monthly'], true)) fail('Choose monthly or one-time.');
if ($category === '') $category = null;
$appUrl = trim($_POST['app_url'] ?? '');
if ($appUrl === '') { $appUrl = null; }
elseif (strlen($appUrl) > 255 || !preg_match('#^https?://#i', $appUrl) || !filter_var($appUrl, FILTER_VALIDATE_URL)) fail('Enter a valid link starting with http:// or https://');
$d = DateTime::createFromFormat('Y-m-d', $due);
if (!$d || $d->format('Y-m-d') !== $due)     fail('Choose a valid due date.');

// ---------- CREATE ----------
if ($action === 'create') {
    $stmt = $conn->prepare("INSERT INTO subscriptions (acc_id, name, price, due_date, status, category, frequency, app_url) VALUES (?, ?, ?, ?, 'unpaid', ?, ?, ?)");
    $stmt->bind_param('isdssss', $accId, $name, $price, $due, $category, $frequency, $appUrl);
    $stmt->execute();
    log_activity($conn, $_SESSION['user_id'] ?? null, 'bill_created', $name);
    echo json_encode(['success' => true, 'message' => 'Payment added.']);
    exit;
}

// ---------- UPDATE ----------
$stmt = $conn->prepare('SELECT status FROM subscriptions WHERE sub_id = ? AND acc_id = ?');
$stmt->bind_param('ii', $id, $accId);
$stmt->execute();
$row = $stmt->get_result()->fetch_assoc();
if (!$row) fail('Payment not found.');

$status = $_POST['status'] ?? $row['status'];
if (!in_array($status, ['paid', 'unpaid'], true)) $status = $row['status'];

$stmt = $conn->prepare('UPDATE subscriptions SET name = ?, price = ?, due_date = ?, status = ?, category = ?, frequency = ?, app_url = ? WHERE sub_id = ? AND acc_id = ?');
$stmt->bind_param('sdsssssii', $name, $price, $due, $status, $category, $frequency, $appUrl, $id, $accId);
$stmt->execute();
log_activity($conn, $_SESSION['user_id'] ?? null, 'bill_updated', $name);
echo json_encode(['success' => true, 'message' => 'Payment updated.']);
