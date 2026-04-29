<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php.inc';
require_once __DIR__ . '/../includes/db.php.inc';
require_once __DIR__ . '/../includes/Service.php';

startSessionWithTimeout();

function setFlash(string $type, string $msg): void
{
  $_SESSION['flash_type'] = $type;
  $_SESSION['flash_msg']  = $msg;

  // compatibility with pages that read other keys
  $_SESSION['flash_success'] = ($type === 'success') ? $msg : null;
  $_SESSION['flash_error']   = ($type === 'error') ? $msg : null;
}

function safeLocalRedirect(string $path): void
{
  $path = trim($path);

  if ($path === '' || strpos($path, '://') !== false || strpos($path, '//') === 0) {
    header('Location: browse_services.php');
    exit;
  }

  header('Location: ' . $path);
  exit;
}

function normalizeCart(): void
{
  $cart = $_SESSION['cart'] ?? [];
  if (!is_array($cart)) {
    $_SESSION['cart'] = [];
    return;
  }

  $normalized = [];

  foreach ($cart as $item) {
    if ($item instanceof Service) {
      $normalized[] = $item;
      continue;
    }

    if (is_array($item) && isset($item['service_id'])) {
      $normalized[] = new Service($item);
      continue;
    }
  }

  $_SESSION['cart'] = $normalized;
}

$serviceId = (string)($_POST['service_id'] ?? '');
$returnTo  = (string)($_POST['return_to'] ?? 'browse_services.php');
$intent    = (string)($_POST['intent'] ?? 'add'); // "add" or "order"

// redirect target after success
$successRedirect = ($intent === 'order') ? 'checkout.php' : $returnTo;

$serviceId = trim($serviceId);
if ($serviceId === '') {
  setFlash('error', 'Invalid service.');
  safeLocalRedirect($returnTo);
}

if (!isLoggedIn()) {
  setFlash('error', 'Please login to add services to your cart.');
  header('Location: login.php?next=' . urlencode($returnTo));
  exit;
}

$user = currentUser() ?? [];
$role = (string)($user['role'] ?? '');

if ($role !== 'Client') {
  setFlash('error', 'Please login as client to add to cart.');
  header('Location: login.php');
  exit;
}

$pdo = getPDO();

$stmt = $pdo->prepare("
  SELECT
    s.service_id,
    s.title,
    s.price,
    s.delivery_time,

    s.revisions_included,
    s.revisions_included AS revisions,

    s.image_1 AS main_image_path,
    s.image_1 AS thumbnail,

    s.status,
    s.created_date AS created_at,
    s.created_date,

    s.freelancer_id,
    CONCAT(u.first_name, ' ', u.last_name) AS freelancer_name,

    s.category AS category,
    s.category AS category_name,
    s.subcategory

  FROM services s
  JOIN users u ON u.user_id = s.freelancer_id
  WHERE s.service_id = :sid
  LIMIT 1
");
$stmt->execute(['sid' => $serviceId]);
$row = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$row) {
  setFlash('error', 'Service not found.');
  safeLocalRedirect($returnTo);
}

if (strcasecmp((string)$row['status'], 'Active') !== 0) {
  setFlash('error', 'This service is inactive.');
  safeLocalRedirect($returnTo);
}

if ((string)($row['freelancer_id'] ?? '') === (string)($user['user_id'] ?? '')) {
  setFlash('error', 'You cannot order your own service.');
  safeLocalRedirect($returnTo);
}

normalizeCart();
$cart = $_SESSION['cart'];

foreach ($cart as $item) {
  if ($item instanceof Service) {
    if ((string)$item->getServiceId() === (string)$serviceId) {
      if ($intent === 'order') {
        setFlash('success', 'Service already in your cart. Proceeding to checkout.');
        safeLocalRedirect('checkout.php');
      }

      setFlash('error', 'Service already in cart');
      safeLocalRedirect($returnTo);
    }
  }
}

$row['added_at'] = date('Y-m-d H:i:s');

$cart[] = new Service($row);
$_SESSION['cart'] = $cart;

if ($intent === 'order') {
  setFlash('success', 'Service added. Proceeding to checkout.');
  safeLocalRedirect('checkout.php');
}

setFlash('success', 'Service added to cart successfully!');
safeLocalRedirect($returnTo);
