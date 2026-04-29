<?php

require_once __DIR__ . '/../includes/db.php.inc';
require_once __DIR__ . '/../includes/auth.php.inc';

if (session_status() === PHP_SESSION_NONE) {
  session_start();
}

function h(string $s): string
{
  return htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
}

function assetUrl(string $path): string
{
  $path = trim($path);
  if ($path === '') {
    return '../img/.gitkeep';
  }
  if (preg_match('#^https?://#i', $path)) {
    return $path;
  }
  $path = ltrim($path, '/');
  return '../' . $path;
}

function formatMoney($amount): string
{
  return '$' . number_format((float)$amount, 2);
}

function formatDeliveryTime(string $raw): string
{
  $raw = trim($raw);
  if ($raw === '') return '';


  if (ctype_digit($raw)) {
    return $raw . ' days';
  }


  if (stripos($raw, 'day') !== false) {
    return $raw;
  }

  // Fallback: keep raw
  return $raw;
}

function formatRevisions(string $raw): string
{
  $raw = trim($raw);
  if ($raw === '') return '';


  $lower = strtolower($raw);
  if ($lower === 'unlimited' || $lower === '∞') {
    return 'Unlimited';
  }

  if (ctype_digit($raw)) {
    return $raw . ' included';
  }

  if (stripos($raw, 'included') !== false || stripos($raw, 'unlimited') !== false) {
    return $raw;
  }

  return $raw;
}


function detectUsersMemberSinceColumn(PDO $pdo): string
{
  $candidates = [
    'created_date',
    'created_at',
    'registration_date',
    'registered_at',
    'join_date',
    'joined_date'
  ];

  $in = implode(',', array_fill(0, count($candidates), '?'));

  $sql = "
    SELECT COLUMN_NAME
    FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'users'
      AND COLUMN_NAME IN ($in)
  ";

  try {
    $st = $pdo->prepare($sql);
    $st->execute($candidates);
    $rows = $st->fetchAll(PDO::FETCH_COLUMN);

    if (!is_array($rows) || empty($rows)) {
      return '';
    }

    $set = array_flip($rows);
    foreach ($candidates as $c) {
      if (isset($set[$c])) {
        return $c;
      }
    }
    return '';
  } catch (Throwable $e) {
    return '';
  }
}


$serviceId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$serviceId) {
  http_response_code(400);
  $pageTitle = 'Service not found';
  $errorMessage = 'Service not found.';
  $flashSuccess = (string)($_SESSION['flash_success'] ?? '');
  $flashError   = (string)($_SESSION['flash_error'] ?? '');
  unset($_SESSION['flash_success'], $_SESSION['flash_error']);
  ?>
  <!doctype html>
  <html lang="en">
  <head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <title><?= h($pageTitle) ?></title>
    <link rel="stylesheet" href="../css/style.css" />
  </head>
  <body>
  <div class="app-shell">
    <?php include __DIR__ . '/../includes/header.php.inc'; ?>
    <div class="app-body">
      <?php include __DIR__ . '/../includes/nav.php.inc'; ?>
      <main class="page">
        <?php if ($flashSuccess !== ''): ?>
          <div class="alert alert-success"><?= h($flashSuccess) ?></div>
        <?php endif; ?>
        <?php if ($flashError !== ''): ?>
          <div class="alert alert-danger"><?= h($flashError) ?></div>
        <?php endif; ?>
        <div class="alert alert-danger"><?= h($errorMessage) ?></div>
      </main>
    </div>
  </div>
  </body>
  </html>
  <?php
  exit;
}

$isAuth = isLoggedIn();
$user = $_SESSION['user'] ?? null;
$currentUserId = (string)($user['user_id'] ?? '');
$currentRole = (string)($user['role'] ?? '');

$pdo = getPDO();

$stmt = $pdo->prepare(
  "SELECT
      s.*,
      u.user_id AS freelancer_user_id,
      u.first_name,
      u.last_name,
      u.profile_photo
   FROM services s
   JOIN users u ON u.user_id = s.freelancer_id
   WHERE s.service_id = ?
   LIMIT 1"
);
$stmt->execute([$serviceId]);
$service = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$service) {
  http_response_code(404);
  $pageTitle = 'Service not found';
  $errorMessage = 'Service not found.';
  ?>
  <!doctype html>
  <html lang="en">
  <head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <title><?= h($pageTitle) ?></title>
    <link rel="stylesheet" href="../css/style.css" />
  </head>
  <body>
  <div class="app-shell">
    <?php include __DIR__ . '/../includes/header.php.inc'; ?>
    <div class="app-body">
      <?php include __DIR__ . '/../includes/nav.php.inc'; ?>
      <main class="page">
        <div class="alert alert-danger"><?= h($errorMessage) ?></div>
      </main>
    </div>
  </div>
  </body>
  </html>
  <?php
  exit;
}

$ownerId = (string)($service['freelancer_id'] ?? '');
$isOwner = $isAuth && $currentUserId !== '' && $currentUserId === $ownerId;

$status = (string)($service['status'] ?? '');
$canViewInactive = $isOwner; // UC7: owner can view even if inactive

if (strcasecmp($status, 'Active') !== 0 && !$canViewInactive) {
  http_response_code(404);
  $pageTitle = 'Service not available';
  $errorMessage = 'Service no longer available.';
  ?>
  <!doctype html>
  <html lang="en">
  <head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <title><?= h($pageTitle) ?></title>
    <link rel="stylesheet" href="../css/style.css" />
  </head>
  <body>
  <div class="app-shell">
    <?php include __DIR__ . '/../includes/header.php.inc'; ?>
    <div class="app-body">
      <?php include __DIR__ . '/../includes/nav.php.inc'; ?>
      <main class="page">
        <div class="alert alert-danger"><?= h($errorMessage) ?></div>
      </main>
    </div>
  </div>
  </body>
  </html>
  <?php
  exit;
}


$memberSince = '';
$memberCol = detectUsersMemberSinceColumn($pdo);
if ($memberCol !== '') {
  try {

    $st = $pdo->prepare("SELECT `$memberCol` AS ms FROM users WHERE user_id = ? LIMIT 1");
    $st->execute([(string)($service['freelancer_user_id'] ?? '')]);
    $row = $st->fetch(PDO::FETCH_ASSOC);
    $memberSince = (string)($row['ms'] ?? '');
  } catch (Throwable $e) {
    $memberSince = '';
  }
}


$flashSuccess = (string)($_SESSION['flash_success'] ?? '');
if ($flashSuccess !== '') unset($_SESSION['flash_success']);
$flashError = (string)($_SESSION['flash_error'] ?? '');
if ($flashError !== '') unset($_SESSION['flash_error']);


try {
  $pdo->prepare("UPDATE services SET view_count = COALESCE(view_count, 0) + 1 WHERE service_id = ?")
    ->execute([$serviceId]);
} catch (Throwable $e) {

}


$cookieName = 'recently_viewed_services';
$recentIds = [];

if (!empty($_COOKIE[$cookieName])) {
  $parts = explode(',', (string)$_COOKIE[$cookieName]);
  foreach ($parts as $p) {
    $p = trim($p);
    if ($p !== '' && ctype_digit($p)) {
      $recentIds[] = $p;
    }
  }
}

$serviceIdStr = (string)$serviceId;
$recentIds = array_values(array_filter($recentIds, fn($x) => $x !== $serviceIdStr));
$recentIds[] = $serviceIdStr;

while (count($recentIds) > 5) {
  array_shift($recentIds);
}

setcookie($cookieName, implode(',', $recentIds), time() + (60 * 60 * 24 * 30), '/');


$recentServices = [];
$otherIds = array_values(array_filter($recentIds, fn($x) => $x !== $serviceIdStr));

if (!empty($otherIds)) {
  $ordered = array_reverse($otherIds);

  $placeholders = implode(',', array_fill(0, count($ordered), '?'));
  $orderList = implode(',', array_fill(0, count($ordered), '?'));

  $sql = "
    SELECT s.service_id, s.title, s.price,
           s.status,
           s.image_1,
           s.featured_status
    FROM services s
    WHERE s.service_id IN ($placeholders)
      AND s.status = 'Active'
    ORDER BY FIELD(s.service_id, $orderList)
    LIMIT 4
  ";

  $params = array_merge($ordered, $ordered);
  $st = $pdo->prepare($sql);
  $st->execute($params);
  $recentServices = $st->fetchAll(PDO::FETCH_ASSOC);
}


$pageTitle = (string)($service['title'] ?? 'Service Detail');

$title = (string)($service['title'] ?? '');
$category = (string)($service['category'] ?? '');
$subcategory = (string)($service['subcategory'] ?? '');
$description = (string)($service['description'] ?? '');

$price = (float)($service['price'] ?? 0);
$deliveryTimeRaw = (string)($service['delivery_time'] ?? '');
$revisionsRaw = (string)($service['revisions_included'] ?? '');

$deliveryTime = formatDeliveryTime($deliveryTimeRaw);
$revisions = formatRevisions($revisionsRaw);

$freelancerName = trim((string)($service['first_name'] ?? '') . ' ' . (string)($service['last_name'] ?? ''));
$freelancerPhoto = assetUrl((string)($service['profile_photo'] ?? ''));

/* images */
$img1 = assetUrl((string)($service['image_1'] ?? ''));
$img2 = assetUrl((string)($service['image_2'] ?? ''));
$img3 = assetUrl((string)($service['image_3'] ?? ''));

$img2IsReal = !str_ends_with($img2, 'img/.gitkeep');
$img3IsReal = !str_ends_with($img3, 'img/.gitkeep');


$isClient = $isAuth && strcasecmp($currentRole, 'Client') === 0;

$showPurchase = $isClient;
$showEdit = $isAuth && $isOwner && strcasecmp($currentRole, 'Freelancer') === 0;

$showEdit = $isAuth && $isOwner && strcasecmp($currentRole, 'Freelancer') === 0;

$profileLink = 'profile.php?id=' . urlencode((string)($service['freelancer_id'] ?? ''));
$editLink = 'edit-service.php?id=' . urlencode((string)$serviceId);

?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title><?= h($pageTitle) ?></title>
  <link rel="stylesheet" href="../css/style.css" />
</head>
<body>
<div class="app-shell">
  <?php include __DIR__ . '/../includes/header.php.inc'; ?>

  <div class="app-body">
    <?php include __DIR__ . '/../includes/nav.php.inc'; ?>

    <main class="page">
      <?php if ($flashSuccess !== ''): ?>
        <div class="alert alert-success"><?= h($flashSuccess) ?></div>
      <?php endif; ?>
      <?php if ($flashError !== ''): ?>
        <div class="alert alert-danger"><?= h($flashError) ?></div>
      <?php endif; ?>

      <?php if ($status !== '' && strcasecmp($status, 'Active') !== 0): ?>
        <div class="alert alert-warning">
          This service is currently inactive and not visible to clients.
        </div>
      <?php endif; ?>

      <div class="service-detail-page">
        <div class="service-detail-layout">
          <!-- Left column -->
          <section class="service-detail-left">
            <div class="image-gallery">
              <div class="main-image">
                <?php if ($img2IsReal): ?>
                  <img id="img2" class="gallery-image" src="<?= h($img2) ?>" alt="<?= h($title) ?>" />
                <?php endif; ?>
                <?php if ($img3IsReal): ?>
                  <img id="img3" class="gallery-image" src="<?= h($img3) ?>" alt="<?= h($title) ?>" />
                <?php endif; ?>
                <img id="img1" class="gallery-image gallery-default" src="<?= h($img1) ?>" alt="<?= h($title) ?>" />
              </div>

              <div class="thumbnails">
                <a class="thumbnail" href="service-detail.php?id=<?= urlencode((string)$serviceId) ?>#img1">
                  <img src="<?= h($img1) ?>" alt="Image 1" />
                </a>

                <?php if ($img2IsReal): ?>
                  <a class="thumbnail" href="service-detail.php?id=<?= urlencode((string)$serviceId) ?>#img2">
                    <img src="<?= h($img2) ?>" alt="Image 2" />
                  </a>
                <?php endif; ?>

                <?php if ($img3IsReal): ?>
                  <a class="thumbnail" href="service-detail.php?id=<?= urlencode((string)$serviceId) ?>#img3">
                    <img src="<?= h($img3) ?>" alt="Image 3" />
                  </a>
                <?php endif; ?>
              </div>
            </div>

            <h1 class="service-title"><?= h($title) ?></h1>

            <div class="category-breadcrumb">
              <?= h($category) ?> &gt; <?= h($subcategory) ?>
            </div>

            <div class="user-card">
              <div class="user-avatar">
                <img src="<?= h($freelancerPhoto) ?>" alt="<?= h($freelancerName) ?>" />
              </div>
              <div class="user-meta">
                <div class="user-name">
                  <a href="<?= h($profileLink) ?>"><?= h($freelancerName) ?></a>
                </div>
                <?php if ($memberSince !== '' && strtotime($memberSince) !== false): ?>
                  <div class="user-sub">Member since: <?= h(date('M Y', strtotime($memberSince))) ?></div>
                <?php endif; ?>
              </div>
            </div>

            <div class="service-description">
              <h2>About This Service</h2>
              <div class="service-description-text">
                <?= nl2br(h($description)) ?>
              </div>
            </div>
          </section>

          <!-- Right column -->
          <aside class="service-detail-right">
            <div class="booking-card">
              <div class="price-display">
                <div class="price-label">Starting at</div>
                <div class="price-amount"><?= h(formatMoney($price)) ?></div>
              </div>

              <div class="info-item">
                <span class="info-label">
                  <img class="info-icon" src="../img/delivery-time.png" alt="Delivery time" />
                  <?= h('Delivery time') ?>
                </span>
                <span><?= h($deliveryTime !== '' ? $deliveryTime : '-') ?></span>
              </div>
              <div class="info-item">
                <span class="info-label">
                  <img class="info-icon" src="../img/revisions.png" alt="Revisions" />
                  <?= h('Revisions') ?>
                </span>
                <span><?= h($revisions !== '' ? $revisions : '-') ?></span>
              </div>

              <?php if (!$isAuth): ?>
                <a class="btn btn-primary" href="login.php?redirect=<?= urlencode('service-detail.php?id=' . (string)$serviceId) ?>">
                  Login to Order
                </a>
                <a class="btn btn-outline" href="contact-freelancer.php">
                  Contact Freelancer
                </a>

              <?php elseif ($showEdit): ?>
                <a class="btn btn-primary" href="<?= h($editLink) ?>">Edit Service</a>

              <?php elseif ($showPurchase): ?>
                <div class="booking-actions">
                  <!-- Add to Cart first -->
                  <form method="post" action="cart-add.php">
                    <input type="hidden" name="service_id" value="<?= (int)$serviceId ?>">
                    <input type="hidden" name="intent" value="add">
                    <input type="hidden" name="return_to" value="service-detail.php?id=<?= urlencode((string)$serviceId) ?>">
                    <button type="submit" class="btn btn-primary">Add to Cart</button>
                  </form>

                  <!-- Order Now second -->
                  <form method="post" action="cart-add.php">
                    <input type="hidden" name="service_id" value="<?= (int)$serviceId ?>">
                    <input type="hidden" name="intent" value="order">
                    <input type="hidden" name="return_to" value="service-detail.php?id=<?= urlencode((string)$serviceId) ?>">
                    <button type="submit" class="btn btn-secondary">Order Now</button>
                  </form>

                  <a class="btn btn-outline" href="contact-freelancer.php">
                    Contact Freelancer
                  </a>
                </div>
              <?php endif; ?>
            </div>
          </aside>
        </div>

        <?php if (!empty($recentServices)): ?>
          <h2 class="recently-viewed-title">Recently Viewed</h2>
          <div class="services-grid">
            <?php foreach ($recentServices as $rs): ?>
              <?php
              $rsImgRaw = (string)($rs['image_1'] ?? '');
              $rsImg = assetUrl($rsImgRaw);
              $rsFeatured = (string)($rs['featured_status'] ?? 'No');
              ?>
              <div class="service-card">
                <a class="service-card-link" href="service-detail.php?id=<?= urlencode((string)$rs['service_id']) ?>">
                  <img class="service-card-image" src="<?= h($rsImg) ?>" alt="<?= h((string)$rs['title']) ?>" />
                  <div class="service-card-body">
                    <div class="service-card-title"><?= h((string)$rs['title']) ?></div>
                    <div class="service-card-meta">
                      <span><?= h(formatMoney((float)$rs['price'])) ?></span>
                      <?php if (strcasecmp($rsFeatured, 'Yes') === 0): ?>
                        <span class="badge badge-featured">Featured</span>
                      <?php endif; ?>
                    </div>
                  </div>
                </a>
              </div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>
    </main>
  </div>
  <?php require_once __DIR__ . "/../includes/footer.php.inc"; ?>
</div>
</body>
</html>
