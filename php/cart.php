<?php
declare(strict_types=1);

require_once __DIR__ . "/../includes/Service.php";
require_once __DIR__ . "/../includes/db.php.inc";
require_once __DIR__ . "/../includes/auth.php.inc";

startSessionWithTimeout();


function setFlash(string $type, string $msg): void
{
  $type = strtolower(trim($type));
  if ($type !== "success" && $type !== "error" && $type !== "warning") $type = "info";

  $_SESSION["flash_type"] = $type;
  $_SESSION["flash_msg"]  = $msg;

  if ($type === "success") {
    $_SESSION["flash_success"] = $msg;
    unset($_SESSION["flash_error"]);
  } elseif ($type === "error") {
    $_SESSION["flash_error"] = $msg;
    unset($_SESSION["flash_success"]);
  } else {
    unset($_SESSION["flash_success"], $_SESSION["flash_error"]);
  }
}

function pullFlash(): array
{
  $type = (string)($_SESSION["flash_type"] ?? "");
  $msg  = (string)($_SESSION["flash_msg"] ?? "");

  if ($msg === "") {
    $fs = (string)($_SESSION["flash_success"] ?? "");
    $fe = (string)($_SESSION["flash_error"] ?? "");
    if ($fs !== "") { $type = "success"; $msg = $fs; }
    elseif ($fe !== "") { $type = "error"; $msg = $fe; }
  }

  if ($msg !== "") {
    unset($_SESSION["flash_type"], $_SESSION["flash_msg"], $_SESSION["flash_success"], $_SESSION["flash_error"]);
  }

  return [$type, $msg];
}


function h(string $s): string
{
  return htmlspecialchars($s, ENT_QUOTES, "UTF-8");
}

function assetPath(string $p = ""): string
{
  $p = trim($p);
  if ($p === "") return "../img/.gitkeep";
  if (preg_match("#^https?://#i", $p)) return $p;
  if (strpos($p, "/") === 0) return ".." . $p;
  if (strpos($p, "../") === 0) return $p;
  return "../" . ltrim($p, "/");
}

function tableColumns(PDO $pdo, string $table): array
{
  $st = $pdo->prepare("
    SELECT COLUMN_NAME
    FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = :t
  ");
  $st->execute(["t" => $table]);
  $cols = $st->fetchAll(PDO::FETCH_COLUMN);
  if (!is_array($cols)) return [];
  return array_values(array_unique(array_map("strtolower", array_map("strval", $cols))));
}

if (!isLoggedIn()) {
  setFlash("error", "Please login as client to view cart");

  $login = file_exists(__DIR__ . "/login.php") ? "login.php" : "../login.php";

  header("Location: " . $login
    . "?error=" . urlencode("Please login as client to view cart")
    . "&next=" . urlencode($_SERVER["REQUEST_URI"] ?? "/php/cart.php")
  );
  exit;
}

$user = currentUser() ?? [];
$role = (string)($user["role"] ?? "");

if ($role !== "Client") {
  setFlash("error", "Please login as client to view cart");

  $login = file_exists(__DIR__ . "/login.php") ? "login.php" : "../login.php";

  header("Location: " . $login
    . "?error=" . urlencode("Please login as client to view cart")
    . "&next=" . urlencode($_SERVER["REQUEST_URI"] ?? "/php/cart.php")
  );
  exit;
}

$pdo = getPDO();

if (!isset($_SESSION["cart"]) || !is_array($_SESSION["cart"])) {
  $_SESSION["cart"] = [];
}

$cartItems = [];
foreach ($_SESSION["cart"] as $it) {
  if ($it instanceof Service) {
    $cartItems[] = $it;
    continue;
  }
  if (is_array($it) && isset($it["service_id"])) {
    $cartItems[] = new Service($it);
  }
}

// ===== Actions =====
if ($_SERVER["REQUEST_METHOD"] === "POST") {
  $action = trim((string)($_POST["action"] ?? ""));

  if ($action === "proceed_to_checkout") {

    if (empty($cartItems)) {
      setFlash("error", "Your cart is empty.");
      header("Location: browse_services.php");
      exit;
    }

    $warnings = [];
    $kept = [];

    foreach ($cartItems as $svc) {
      $sid = (int)$svc->getServiceId();

      $st = $pdo->prepare("SELECT title, status FROM services WHERE service_id = ? LIMIT 1");
      $st->execute([$sid]);
      $row = $st->fetch();

      if (!$row) {
        $warnings[] = "Service '" . $svc->getTitle() . "' is no longer available and has been removed";
        continue;
      }

      $status = (string)($row["status"] ?? "");
      if (strcasecmp($status, "Active") !== 0) {
        $title = (string)($row["title"] ?? $svc->getTitle());
        $warnings[] = "Service '" . $title . "' is no longer available and has been removed";
        continue;
      }

      $kept[] = $svc;
    }

    $_SESSION["cart"] = $kept;

    if (!empty($warnings)) {
      setFlash("warning", implode(" | ", $warnings));
    }

    if (empty($kept)) {
      setFlash("error", "Your cart is empty.");
      header("Location: browse_services.php");
      exit;
    }

    header("Location: checkout.php");
    exit;
  }
}

$subtotal = 0.0;
$feeTotal = 0.0;
$grandTotal = 0.0;

foreach ($cartItems as $svc) {
  $subtotal += (float)$svc->getPrice();
  $feeTotal += (float)$svc->calculateServiceFee();
  $grandTotal += (float)$svc->getTotalWithFee();
}

$recentServices = [];
$cookieName = "recently_viewed_services";
$raw = trim((string)($_COOKIE[$cookieName] ?? ""));
$ids = [];

if ($raw !== "") {
  $parts = array_filter(array_map("trim", explode(",", $raw)));
  foreach ($parts as $p) {
    if ($p !== "" && preg_match("/^\\d{1,20}$/", $p)) $ids[] = $p; // numeric ids
  }
}

if (!empty($ids)) {
  $ids = array_values(array_unique($ids));

  $sCols = tableColumns($pdo, "services");
  $uCols = tableColumns($pdo, "users");

  $userCol = in_array("user_id", $sCols, true)
    ? "user_id"
    : (in_array("freelancer_id", $sCols, true) ? "freelancer_id" : "user_id");

  $userPk  = in_array("user_id", $uCols, true) ? "user_id" : "id";

  $imgCol = null;
  foreach (["thumbnail", "image_1", "main_image_path", "image"] as $cand) {
    if (in_array($cand, $sCols, true)) { $imgCol = $cand; break; }
  }
  $imgExpr = $imgCol ? "s.$imgCol" : "''";

  $ph = implode(",", array_fill(0, count($ids), "?"));
  $rs = $pdo->prepare("
    SELECT
      s.service_id,
      s.title,
      s.price,
      $imgExpr AS main_image_path,
      u.first_name,
      u.last_name,
      u.profile_photo
    FROM services s
    JOIN users u ON u.$userPk = s.$userCol
    WHERE s.service_id IN ($ph)
      AND s.status = 'Active'
  ");
  $rs->execute($ids);
  $rows = $rs->fetchAll();

  if (is_array($rows) && !empty($rows)) {
    $pos = array_flip($ids);
    usort($rows, function ($a, $b) use ($pos) {
      $pa = $pos[(string)$a["service_id"]] ?? 999;
      $pb = $pos[(string)$b["service_id"]] ?? 999;
      return $pb <=> $pa;
    });

    $recentServices = array_slice($rows, 0, 4);
  }
}

[$flashType, $flashMsg] = pullFlash();
$activePage = "cart";
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Shopping Cart</title>
  <link rel="stylesheet" href="../css/style.css">
</head>
<body>

<div class="app-shell">

  <?php include __DIR__ . "/../includes/header.php.inc"; ?>

  <div class="app-body">
    <?php include __DIR__ . "/../includes/nav.php.inc"; ?>

    <main class="main-content">

      <?php if ($flashMsg !== ""): ?>
        <?php
        $msgClass = "message-info";
        if ($flashType === "success") $msgClass = "message-success";
        elseif ($flashType === "error" || $flashType === "danger") $msgClass = "message-error";
        elseif ($flashType === "warning") $msgClass = "message-warning";
        ?>
        <div class="message <?php echo $msgClass; ?>">
          <?php echo h($flashMsg); ?>
        </div>
      <?php endif; ?>

      <?php if (empty($cartItems)): ?>

        <section class="card">
          <div class="empty-cart">
            <img class="empty-cart-icon-img" src="../img/empty-cart.png" alt="Empty cart">
            <div class="empty-cart-message">Your cart is empty</div>
            <a class="btn btn-primary" href="browse_services.php">Browse Services</a>
          </div>
        </section>

        <?php if (!empty($recentServices)): ?>
          <!-- IMPORTANT: add recently-viewed-section so your CSS applies -->
          <section class="card recently-viewed-section">
            <h2 class="heading-secondary recently-viewed-title">Recently Viewed Services</h2>

            <!-- IMPORTANT: use services-grid so your CSS applies -->
            <div class="services-grid">
              <?php foreach ($recentServices as $r): ?>
                <?php
                $rid    = (int)($r["service_id"] ?? 0);
                $rtitle = (string)($r["title"] ?? "");
                $rprice = (float)($r["price"] ?? 0);
                $rimg   = assetPath((string)($r["main_image_path"] ?? ""));
                $rname  = trim((string)($r["first_name"] ?? "") . " " . (string)($r["last_name"] ?? ""));
                $rphoto = assetPath((string)($r["profile_photo"] ?? ""));
                ?>
                <a class="service-card" href="service-detail.php?id=<?php echo urlencode((string)$rid); ?>">

                  <div class="service-img">
                    <?php if ($rimg !== "" && $rimg !== "/"): ?>
                      <img src="<?php echo h($rimg); ?>" alt="Service image">
                    <?php else: ?>
                      <div class="img-fallback">No Image</div>
                    <?php endif; ?>
                  </div>

                  <div class="service-body">
                    <div class="service-title"><?php echo h($rtitle); ?></div>

                    <div class="service-freelancer">
                      <div class="freelancer-photo <?php echo ($rphoto === "" || $rphoto === "/") ? "freelancer-photo-fallback" : ""; ?>">
                        <?php if ($rphoto !== "" && $rphoto !== "/"): ?>
                          <img src="<?php echo h($rphoto); ?>" alt="User photo">
                        <?php endif; ?>
                      </div>
                      <div class="freelancer-name"><?php echo h($rname !== "" ? $rname : "Freelancer"); ?></div>
                    </div>

                    <div class="service-price">Starting at $<?php echo number_format($rprice, 2); ?></div>
                  </div>

                </a>
              <?php endforeach; ?>
            </div>
          </section>
        <?php endif; ?>

      <?php else: ?>

        <section class="card">
          <h1 class="heading-primary">Shopping Cart</h1>

          <div class="cart-layout">

            <section class="cart-main">

              <div class="table-wrapper cart-table-wrap">
                <table class="table cart-table">
                  <thead>
                  <tr>
                    <th>Service</th>
                    <th>Freelancer</th>
                    <th>Category</th>
                    <th>Delivery</th>
                    <th>Revisions</th>
                    <th>Price</th>
                    <th></th>
                  </tr>
                  </thead>

                  <tbody>
                  <?php foreach ($cartItems as $svc): ?>
                    <?php
                    $sid = (int)$svc->getServiceId();
                    $thumb = assetPath((string)$svc->getMainImagePath());
                    $title = (string)$svc->getTitle();
                    $freelancerName = (string)$svc->getFreelancerName();
                    $freelancerId = (string)$svc->getFreelancerId();
                    $cat = (string)$svc->getCategoryName();
                    $delivery = (string)$svc->getFormattedDelivery();
                    $revText = (string)$svc->getRevisionsText();
                    $price = (string)$svc->getFormattedPrice();
                    ?>

                    <tr>
                      <td>
                        <a href="service-detail.php?id=<?php echo urlencode((string)$sid); ?>">
                          <img class="cart-thumb" src="<?php echo h($thumb); ?>" alt="Service thumbnail">
                        </a>

                        <div class="cart-title-wrap">
                          <a class="service-title" href="service-detail.php?id=<?php echo urlencode((string)$sid); ?>">
                            <?php echo h($title); ?>
                          </a>
                        </div>
                      </td>

                      <td>
                        <a class="cart-link" href="browse_services.php?freelancer_id=<?php echo urlencode((string)$freelancerId); ?>">
                          <?php echo h($freelancerName); ?>
                        </a>
                      </td>

                      <td class="text-muted"><?php echo h($cat); ?></td>
                      <td><?php echo h($delivery); ?></td>
                      <td><?php echo h($revText); ?></td>
                      <td><strong><?php echo h($price); ?></strong></td>

                      <td>
                        <form method="post" action="cart-remove.php">
                          <input type="hidden" name="service_id" value="<?php echo (int)$sid; ?>">
                          <button type="submit" class="btn btn-danger btn-sm" aria-label="Remove">Remove</button>
                        </form>
                      </td>
                    </tr>

                  <?php endforeach; ?>
                  </tbody>
                </table>
              </div>

            </section>

            <aside class="cart-sidebar">
              <div class="summary-sidebar">
                <h2 class="heading-tertiary">Order Summary</h2>

                <div class="summary-row">
                  <span>Services Subtotal:</span>
                  <span>$<?php echo number_format($subtotal, 2); ?></span>
                </div>

                <div class="summary-row">
                  <span>Service Fee (5%):</span>
                  <span>$<?php echo number_format($feeTotal, 2); ?></span>
                </div>

                <div class="summary-total">
                  <div class="summary-row">
                    <span>Total:</span>
                    <span>$<?php echo number_format($grandTotal, 2); ?></span>
                  </div>
                </div>

                <form method="post" action="cart.php" class="checkout-actions">
                  <input type="hidden" name="action" value="proceed_to_checkout">
                  <button type="submit" class="btn btn-primary full cart-checkout-btn">Proceed to Checkout</button>
                </form>

                <a class="btn btn-secondary full" href="browse_services.php">Continue Shopping</a>
              </div>
            </aside>

          </div>
        </section>

      <?php endif; ?>

    </main>
  </div>

  <?php require_once __DIR__ . "/../includes/footer.php.inc"; ?>

</div>

</body>
</html>
